<?php

declare(strict_types=1);

namespace Meshtastic\ZpsSolver;

/**
 * Pack/unpack ZPS 64-bit records exactly as ZPSModule.cpp does.
 *
 * Reference: src/modules/esp32/ZPSModule.cpp (encodeBSS / encodeBLE / handleReceived).
 *
 *   WiFi record (uint64 LE):  [ |RSSI|:8 | chan:8 | bssid[0..5]:48 ]
 *   BLE  record (uint64 LE):  [ |RSSI|:8 | 0xff:8 | addr[5..0]:48 ]  (addr reversed vs WiFi)
 *
 *   Reply word 0 (uint64 LE): [ flag(0x800000000000) | PDOP<<40 | reserved | timestamp:32 ]
 *   Reply word 1 (uint64 LE): [ latitude_i:32 << 32 | longitude_i:32 ]
 */
final class ZpsCodec
{
    public const BLE_CHANNEL_MARKER = 0xff;
    public const REPLY_FLAG = 0x800000000000; // bit 47 of word 0 signals "reply contains position"

    /**
     * @return array{wifi: list<array{bssid:string, channel:int, rssi:int}>,
     *               ble:  list<array{mac:string, rssi:int}>}
     */
    public static function decodeRequest(string $payload): array
    {
        if (strlen($payload) % 8 !== 0) {
            throw new \RuntimeException('ZPS payload length not a multiple of 8');
        }

        $wifi = [];
        $ble = [];
        $count = intdiv(strlen($payload), 8);
        for ($i = 0; $i < $count; $i++) {
            $word = unpack('P', substr($payload, $i * 8, 8))[1];
            $rssi   = ($word >> 56) & 0xff;
            $marker = ($word >> 48) & 0xff;
            $macHi  = ($word >> 40) & 0xff;
            $macBytes = [];
            for ($b = 0; $b < 6; $b++) {
                $macBytes[] = ($word >> (40 - $b * 8)) & 0xff;
            }
            if ($marker === self::BLE_CHANNEL_MARKER) {
                // Firmware stores BLE addr reversed — put it back in natural order.
                $addr = array_reverse($macBytes);
                $ble[] = [
                    'mac'  => self::macToString($addr),
                    'rssi' => -$rssi,
                ];
            } else {
                // WiFi: marker byte is the channel
                $wifi[] = [
                    'bssid'   => self::macToString($macBytes),
                    'channel' => $marker,
                    'rssi'    => -$rssi,
                ];
            }
        }

        return ['wifi' => $wifi, 'ble' => $ble];
    }

    /**
     * Build the two-word reply payload the firmware expects.
     *
     * @param float $latitude   degrees, WGS84
     * @param float $longitude  degrees, WGS84
     * @param int   $pdop       0..127 (7 bits)
     * @param int   $timestamp  Unix seconds
     */
    public static function encodePositionReply(float $latitude, float $longitude, int $pdop, int $timestamp): string
    {
        $pdop = max(0, min(127, $pdop));
        $word0 = self::REPLY_FLAG
            | (($pdop & 0x7f) << 40)
            | ($timestamp & 0xffffffff);

        $latI = self::degToInt($latitude);
        $lonI = self::degToInt($longitude);
        $word1 = (($latI & 0xffffffff) << 32) | ($lonI & 0xffffffff);

        return pack('P', $word0) . pack('P', $word1);
    }

    /** @param list<int> $bytes */
    private static function macToString(array $bytes): string
    {
        return strtolower(implode(':', array_map(fn (int $b) => sprintf('%02x', $b), $bytes)));
    }

    private static function degToInt(float $deg): int
    {
        // Mirrors firmware int32_t encoding: deg * 1e7, truncated to 32-bit signed.
        $v = (int) round($deg * 1e7);
        // PHP ints are 64-bit; mask to 32 for the pack.
        return $v & 0xffffffff;
    }
}
