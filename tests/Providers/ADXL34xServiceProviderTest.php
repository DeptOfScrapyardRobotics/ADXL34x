<?php

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL343;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL345;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Providers\ADXL34xServiceProvider;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\ConfigPathVessel;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use Voyager\Config\Repository;
use Voyager\NutsAndBolts\ServiceProvider;

it('registers each chip\'s wiring config under the circuits tree, keeping what the app set', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository(['circuits' => ['adxl343' => ['default_config' => 'bench']]]));

    (new ADXL34xServiceProvider($app))->register();
    $config = $app->make('config');

    expect($config->get('circuits.adxl343.default_config'))->toBe('bench')
        ->and($config->get('circuits.adxl345.configs.i2c.slave'))->toBe(0x53)
        ->and($config->get('circuits.adxl345.configs.spi.int1'))->toBe(['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0])
        ->and($config->get('circuits.adxl343.configs.spi.rate'))->toBe(100);
});

it('publishes both configs into config/circuits under the adxl34x-config tag', function (): void {
    $app = new ConfigPathVessel('/app/config');
    $app->registerInstance('config', new Repository);

    $provider = new ADXL34xServiceProvider($app);
    $provider->register();
    $provider->boot();

    $root = dirname(__DIR__, 2).'/config';

    expect(ServiceProvider::pathsToPublish(ADXL34xServiceProvider::class, 'adxl34x-config'))->toBe([
        "{$root}/adxl343.php" => '/app/config/circuits/adxl343.php',
        "{$root}/adxl345.php" => '/app/config/circuits/adxl345.php',
    ]);
});

it('adds both chips to the circuit catalog when one is bound, and boots without one', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository);
    $app->registerInstance('circuit', $catalog = new CircuitRegistry);
    $bare = new ConfigPathVessel;
    $bare->registerInstance('config', new Repository);

    foreach ([$app, $bare] as $vessel) {
        $provider = new ADXL34xServiceProvider($vessel);
        $provider->register();
        $provider->boot();
    }

    expect($catalog->listCircuits())->toBe(['adxl343' => ADXL343::class, 'adxl345' => ADXL345::class])
        ->and($bare->isBound('circuit'))->toBeFalse();
});
