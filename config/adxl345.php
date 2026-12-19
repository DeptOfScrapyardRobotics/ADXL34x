<?php

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xI2CAddress;

/*
| How the chip is wired. Each config names its protocol and holds the i2c() or spi() factory's parameters; an INT
| pin is read only when enabled. range is ±g (2, 4, 8, 16), rate the output data rate in Hz, supply_volts the VS the
| self-test limits scale with.
*/

$int = fn (int $pin): array => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => $pin];
$sensing = ['range' => 2, 'rate' => 100, 'full_resolution' => true, 'low_power' => false, 'supply_volts' => 3.3];

return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'none',
            'device' => '',
            'slave' => ADXL34xI2CAddress::SDO_GROUNDED->value,
            'int1' => $int(0),
            'int2' => $int(1),
            ...$sensing,
        ],
        'spi' => [
            'driver' => 'none',
            'device' => '',
            'chip_select' => 0,
            'speed' => 5_000_000,
            'int1' => $int(0),
            'int2' => $int(1),
            ...$sensing,
        ],
    ],
];
