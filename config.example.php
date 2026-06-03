<?php
// Copy to config.php and adjust.

return [
    // MQTT broker
    'mqtt' => [
        'host'      => 'mqtt.meshtastic.org',
        'port'      => 1883,
        'username'  => 'meshdev',
        'password'  => 'large4cats',
        'client_id' => 'zps-solver-' . bin2hex(random_bytes(4)),
        // Subscription pattern. Default matches any region / channel / node.
        // Format: msh/<region>/2/e/<channel>/<!nodeid>
        'topic_sub' => 'msh/+/2/e/+/+',
        // Publish pattern. {channel} and {nodeid} are substituted per packet.
        // The firmware's mqtt module subscribes to 'msh/<region>/2/e/<channel>/+'
        // and routes packets unicasted to a matching nodeid back into the mesh.
        'topic_pub' => 'msh/EU_868/2/e/{channel}/!zpssolver',
    ],

    // Channel key used for AES-CTR (de)encryption. Base64-encoded.
    // 'AQ==' is the well-known default primary channel key.
    // Set to empty string if your broker hands you already-decrypted packets.
    'channel_psk' => 'AQ==',

    // Our "node id" used as `from` when publishing replies. Must not collide
    // with any real mesh node. Pick a high number outside the normal range.
    'solver_node_num' => 0x7A505300, // 'zPS\0'

    // Geolocator backend. Swap the class name to your own implementation.
    'geolocator' => [
        'class'  => \Meshtastic\ZpsSolver\Geolocator\IchnaeaGeolocator::class,
        'url'    => 'https://api.beacondb.net/v1/geolocate',
        'api_key' => '',      // optional per service
        'timeout_sec' => 5,
    ],

    'log_level' => 'debug',   // debug | info | warn | error
];
