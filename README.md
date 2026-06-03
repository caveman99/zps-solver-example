# ZPS Solver (PHP example)

Reference implementation of a **server-side solver for the Meshtastic ZPS module**
(`src/modules/esp32/ZPSModule.cpp` in the Meshtastic firmware repository). It connects to an MQTT
broker, listens for `ZPS_APP` port packets published by Meshtastic nodes, resolves the WiFi/BLE
fingerprint to a lat/lon via an external geolocation service (Mozilla-Ichnaea compatible), and
publishes a reply packet back to the broker so the firmware can update its position.

This is a working *example* — not a production service. It is intentionally lean so you can read
and adapt it. PHP 8.1+.

## Architecture

```
    node ──MeshPacket(ZPS_APP)──► MQTT broker ──► solver.php
                                                        │ decode 64-bit BSS/BLE records
                                                        │ → call Ichnaea geolocate API
                                                        │ ← lat/lon
                                                        ▼
    node ◄──MeshPacket(ZPS_APP)── MQTT broker ◄── solver.php (encodes position reply)
```

The ZPS wire format is **not protobuf** inside the MeshPacket — it is a plain byte array of
little-endian `uint64_t` records defined in the firmware's `ZPSModule.cpp`:

| record kind | bit 63..56 | bit 55..48 | bit 47..0          |
|-------------|------------|------------|---------------------|
| WiFi BSS    | `|RSSI|`   | channel    | BSSID (MAC)         |
| BLE advert  | `|RSSI|`   | `0xff`     | BLE address (reversed) |
| Position reply (word 0) | flag (bit 47) / PDOP (bits 40-46) / reserved / timestamp (bits 0-31) |
| Position reply (word 1) | `latitude_i` (high 32) / `longitude_i` (low 32)                       |

## Setup

This solver depends on the Meshtastic proto definitions. Clone them as a sibling of this repo
before generating classes:

```bash
git clone https://github.com/meshtastic/protobufs ../protobufs
```

```bash
composer install
./gen-protos.sh               # generates PHP classes from ../protobufs/meshtastic/*.proto
cp config.example.php config.php
$EDITOR config.php            # broker, topic root, channel PSK, geolocator endpoint/key
php bin/solver.php
```

### Channel encryption

Meshtastic MQTT packets are **encrypted with the channel PSK** (AES-256-CTR). Set
`channel_psk` in `config.php` to the base64-encoded key of the channel your ZPS nodes publish on.
The default primary channel key is `AQ==` (expands to a well-known 16-byte default). If your
broker is configured to decrypt server-side (the `proxy_to_client_api` / unencrypted path), use
an empty string and the solver will skip decryption.

### Geolocator

The default `IchnaeaGeolocator` speaks the [Mozilla Location Service
API](https://ichnaea.readthedocs.io/) (deprecated — community replacements like
[BeaconDB](https://beacondb.net/) are compatible). Swap in your own by implementing
`GeolocatorInterface`.

## Files

- [bin/solver.php](bin/solver.php) — entry point, MQTT loop
- [src/ZpsSolver.php](src/ZpsSolver.php) — glue: decode request, call geolocator, encode reply
- [src/ZpsCodec.php](src/ZpsCodec.php) — the `uint64_t` packing/unpacking from ZPSModule.cpp
- [src/MeshtasticCrypto.php](src/MeshtasticCrypto.php) — AES-CTR (de)encryption of MeshPacket payloads
- [src/Geolocator/IchnaeaGeolocator.php](src/Geolocator/IchnaeaGeolocator.php) — reference geolocator

## Caveats

- Reply packets must carry a **fresh packet id**; `service->cancelSending()` on the node only
  cancels the node's own prior packet, not ours.
- MAC addresses marked as randomized/ephemeral (LSB of first byte set) should be filtered before
  sending to a geolocator — most services reject them anyway.
- This solver runs single-threaded. For production, queue geolocator requests and publish replies
  asynchronously so one slow API call can't block the MQTT loop.
