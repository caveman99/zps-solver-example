<?php

declare(strict_types=1);

namespace Meshtastic\ZpsSolver\Geolocator;

interface GeolocatorInterface
{
    /**
     * @param list<array{bssid:string, channel:int, rssi:int}> $wifi
     * @param list<array{mac:string, rssi:int}> $ble
     *
     * @return array{lat:float, lon:float, accuracy_m:float}|null null if no fix
     */
    public function locate(array $wifi, array $ble): ?array;
}
