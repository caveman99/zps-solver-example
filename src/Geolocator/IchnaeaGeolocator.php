<?php

declare(strict_types=1);

namespace Meshtastic\ZpsSolver\Geolocator;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Mozilla Ichnaea-style geolocation API (MLS, BeaconDB, compatible clones).
 *
 * API reference: https://ichnaea.readthedocs.io/en/latest/api/geolocate.html
 */
final class IchnaeaGeolocator implements GeolocatorInterface
{
    public function __construct(
        private readonly string $url,
        private readonly string $apiKey = '',
        private readonly int $timeoutSec = 5,
    ) {
    }

    public function locate(array $wifi, array $ble): ?array
    {
        $wifiAccessPoints = [];
        foreach ($wifi as $w) {
            $wifiAccessPoints[] = [
                'macAddress'         => $w['bssid'],
                'channel'            => $w['channel'],
                'signalStrength'     => $w['rssi'],
            ];
        }
        if (count($wifiAccessPoints) < 2) {
            // Ichnaea requires >=2 APs for a WiFi fix.
            return null;
        }

        $body = [
            'considerIp'       => false,
            'wifiAccessPoints' => $wifiAccessPoints,
        ];

        $url = $this->url;
        if ($this->apiKey !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'key=' . urlencode($this->apiKey);
        }

        $client = new Client(['timeout' => $this->timeoutSec]);
        try {
            $res = $client->post($url, [
                'json'    => $body,
                'headers' => ['Content-Type' => 'application/json'],
            ]);
        } catch (GuzzleException $e) {
            error_log('[geolocator] http error: ' . $e->getMessage());
            return null;
        }

        $data = json_decode((string) $res->getBody(), true);
        if (!is_array($data) || !isset($data['location']['lat'], $data['location']['lng'])) {
            return null;
        }

        return [
            'lat'        => (float) $data['location']['lat'],
            'lon'        => (float) $data['location']['lng'],
            'accuracy_m' => (float) ($data['accuracy'] ?? 5000.0),
        ];
    }
}
