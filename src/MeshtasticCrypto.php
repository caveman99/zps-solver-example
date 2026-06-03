<?php

declare(strict_types=1);

namespace Meshtastic\ZpsSolver;

/**
 * AES-256-CTR (de)encryption of MeshPacket.encrypted payloads.
 *
 * Nonce construction (16 bytes, little-endian):
 *   bytes 0..7  = packet id (uint64, high 32 zero since id is uint32)
 *   bytes 8..11 = from nodeNum (uint32)
 *   bytes 12..15 = 0
 *
 * The channel key is expanded from the base64 PSK:
 *   - "AQ=="      -> the default 16-byte key: D4F1BB3A20290759F0BCFFABCF4E6901
 *   - short keys  -> passed through; implementations typically upgrade to AES-256 by padding,
 *                    but the canonical default expansion is 16 bytes -> AES-128.
 *
 * This helper supports the default PSK + user-provided 16/32 byte keys.
 */
final class MeshtasticCrypto
{
    private const DEFAULT_KEY_HEX = 'd4f1bb3a20290759f0bcffabcf4e6901';

    public static function expandPsk(string $base64): string
    {
        if ($base64 === '') {
            throw new \RuntimeException('empty PSK');
        }
        $raw = base64_decode($base64, true);
        if ($raw === false) {
            throw new \RuntimeException('PSK is not valid base64');
        }
        if (strlen($raw) === 1) {
            // Legacy shortcut: single byte index into the default key table.
            // Byte 0x01 == default primary.
            if ($raw === "\x01") {
                return hex2bin(self::DEFAULT_KEY_HEX);
            }
            throw new \RuntimeException('unsupported short PSK index 0x' . bin2hex($raw));
        }
        if (!in_array(strlen($raw), [16, 32], true)) {
            throw new \RuntimeException('PSK must expand to 16 or 32 bytes, got ' . strlen($raw));
        }
        return $raw;
    }

    public static function transform(string $payload, string $key, int $packetId, int $fromNode): string
    {
        $nonce = pack('P', $packetId & 0xffffffffffffffff)
               . pack('V', $fromNode & 0xffffffff)
               . "\x00\x00\x00\x00";

        $cipher = strlen($key) === 16 ? 'aes-128-ctr' : 'aes-256-ctr';
        $out = openssl_encrypt($payload, $cipher, $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $nonce);
        if ($out === false) {
            throw new \RuntimeException('openssl_encrypt failed: ' . openssl_error_string());
        }
        return $out;
    }
}
