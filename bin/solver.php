<?php

declare(strict_types=1);

use Meshtastic\ZpsSolver\MeshtasticCrypto;
use Meshtastic\ZpsSolver\ZpsSolver;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

require __DIR__ . '/../vendor/autoload.php';

$configFile = __DIR__ . '/../config.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "missing config.php (copy from config.example.php)\n");
    exit(1);
}
$config = require $configFile;

$channelKey = '';
if (!empty($config['channel_psk'])) {
    $channelKey = MeshtasticCrypto::expandPsk($config['channel_psk']);
}

$geoCfg = $config['geolocator'];
/** @var \Meshtastic\ZpsSolver\Geolocator\GeolocatorInterface $geolocator */
$geolocator = new $geoCfg['class'](
    $geoCfg['url'],
    $geoCfg['api_key'] ?? '',
    $geoCfg['timeout_sec'] ?? 5,
);

$mqttCfg = $config['mqtt'];
$mqtt = new MqttClient($mqttCfg['host'], $mqttCfg['port'], $mqttCfg['client_id']);

$settings = (new ConnectionSettings())
    ->setUsername($mqttCfg['username'] ?? null)
    ->setPassword($mqttCfg['password'] ?? null)
    ->setKeepAliveInterval(60)
    ->setReconnectAutomatically(true);

$solver = new ZpsSolver(
    $geolocator,
    $channelKey,
    (int) $config['solver_node_num'],
    $mqttCfg['topic_pub'],
    function (string $topic, string $payload) use ($mqtt): void {
        $mqtt->publish($topic, $payload, MqttClient::QOS_AT_MOST_ONCE, retain: false);
    },
);

$mqtt->connect($settings, true);
fprintf(STDERR, "[zps] connected to %s:%d  sub=%s\n",
    $mqttCfg['host'], $mqttCfg['port'], $mqttCfg['topic_sub']);

$mqtt->subscribe(
    $mqttCfg['topic_sub'],
    function (string $topic, string $payload) use ($solver): void {
        try {
            $solver->onMqttMessage($topic, $payload);
        } catch (\Throwable $e) {
            fprintf(STDERR, "[zps] error handling %s: %s\n", $topic, $e->getMessage());
        }
    },
    MqttClient::QOS_AT_MOST_ONCE,
);

pcntl_async_signals(true);
$stop = false;
pcntl_signal(SIGINT, function () use (&$stop) { $stop = true; });
pcntl_signal(SIGTERM, function () use (&$stop) { $stop = true; });

while (!$stop) {
    $mqtt->loop(true, true);
}

$mqtt->disconnect();
fprintf(STDERR, "[zps] bye\n");
