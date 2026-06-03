<?php

declare(strict_types=1);

namespace Meshtastic\ZpsSolver;

use Meshtastic\Protobufs\Meshtastic\Data;
use Meshtastic\Protobufs\Meshtastic\MeshPacket;
use Meshtastic\Protobufs\Meshtastic\PortNum;
use Meshtastic\Protobufs\Meshtastic\ServiceEnvelope;
use Meshtastic\ZpsSolver\Geolocator\GeolocatorInterface;

/**
 * Pipeline: raw MQTT payload -> ServiceEnvelope -> MeshPacket (decrypt if needed) -> ZPS decode
 *         -> geolocator -> ZPS reply encode -> MeshPacket (encrypt) -> ServiceEnvelope -> MQTT.
 */
final class ZpsSolver
{
    /** @var callable(string $topic, string $payload): void */
    private $publisher;

    public function __construct(
        private readonly GeolocatorInterface $geolocator,
        private readonly string $channelKey,      // raw bytes, may be empty
        private readonly int $solverNodeNum,
        private readonly string $publishTopicTemplate,
        callable $publisher,
    ) {
        $this->publisher = $publisher;
    }

    public function onMqttMessage(string $topic, string $payload): void
    {
        $env = new ServiceEnvelope();
        try {
            $env->mergeFromString($payload);
        } catch (\Throwable $e) {
            return; // not a ServiceEnvelope
        }

        $pkt = $env->getPacket();
        if ($pkt === null) {
            return;
        }

        $data = $this->extractData($pkt);
        if ($data === null || $data->getPortnum() !== PortNum::ZPS_APP) {
            return;
        }

        $requestPayload = $data->getPayload();
        if ($requestPayload === '') {
            return;
        }

        $decoded = ZpsCodec::decodeRequest($requestPayload);
        $wifiCount = count($decoded['wifi']);
        $bleCount = count($decoded['ble']);
        fprintf(STDERR, "[zps] request from !%08x  wifi=%d  ble=%d\n",
            $pkt->getFrom(), $wifiCount, $bleCount);

        if ($wifiCount === 0 && $bleCount === 0) {
            return;
        }

        $fix = $this->geolocator->locate($decoded['wifi'], $decoded['ble']);
        if ($fix === null) {
            fprintf(STDERR, "[zps] no fix from geolocator\n");
            return;
        }

        // PDOP heuristic: accuracy in km, clamped to the 7-bit field.
        $pdop = (int) round($fix['accuracy_m'] / 1000.0);
        $pdop = max(1, min(127, $pdop));

        $replyPayload = ZpsCodec::encodePositionReply(
            $fix['lat'],
            $fix['lon'],
            $pdop,
            time(),
        );

        fprintf(STDERR, "[zps] reply -> !%08x  lat=%.6f lon=%.6f pdop=%d\n",
            $pkt->getFrom(), $fix['lat'], $fix['lon'], $pdop);

        $this->publishReply($env, $pkt, $replyPayload);
    }

    private function extractData(MeshPacket $pkt): ?Data
    {
        if ($pkt->getPayloadVariant() === 'decoded') {
            return $pkt->getDecoded();
        }
        if ($pkt->getPayloadVariant() === 'encrypted' && $this->channelKey !== '') {
            $plain = MeshtasticCrypto::transform(
                $pkt->getEncrypted(),
                $this->channelKey,
                $pkt->getId(),
                $pkt->getFrom(),
            );
            $data = new Data();
            try {
                $data->mergeFromString($plain);
            } catch (\Throwable) {
                return null;
            }
            return $data;
        }
        return null;
    }

    private function publishReply(ServiceEnvelope $origEnv, MeshPacket $origPkt, string $zpsPayload): void
    {
        $reply = new Data();
        $reply->setPortnum(PortNum::ZPS_APP);
        $reply->setPayload($zpsPayload);

        $replyPkt = new MeshPacket();
        $replyPkt->setFrom($this->solverNodeNum);
        $replyPkt->setTo($origPkt->getFrom());        // unicast back to the requester
        $replyPkt->setChannel($origPkt->getChannel());
        $replyPkt->setId(random_int(1, 0x7fffffff));
        $replyPkt->setHopLimit(3);
        $replyPkt->setWantAck(false);

        $dataBytes = $reply->serializeToString();
        if ($this->channelKey !== '') {
            $replyPkt->setEncrypted(MeshtasticCrypto::transform(
                $dataBytes,
                $this->channelKey,
                $replyPkt->getId(),
                $replyPkt->getFrom(),
            ));
        } else {
            $replyPkt->setDecoded($reply);
        }

        $outEnv = new ServiceEnvelope();
        $outEnv->setPacket($replyPkt);
        $outEnv->setChannelId($origEnv->getChannelId());
        $outEnv->setGatewayId(sprintf('!%08x', $this->solverNodeNum));

        $topic = strtr($this->publishTopicTemplate, [
            '{channel}' => $origEnv->getChannelId(),
            '{nodeid}'  => sprintf('!%08x', $this->solverNodeNum),
        ]);

        ($this->publisher)($topic, $outEnv->serializeToString());
    }
}
