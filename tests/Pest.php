<?php

/*
| Proven against FakeADXLChip, the register map as both data sheets give it, behind a fake I2C or SPI bus that
| logs each transaction it is handed. Nothing here touches a bus. The live checks are the ADXL343 on the Pi Zero's
| I2C bus and the ADXL345 on the FT232H's SPI.
*/

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL343;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL345;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\ConfigPathVessel;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeADXLChip;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeADXLOnI2C;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeADXLOnSPI;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeDigitalIOConnectionDriver;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeI2CConnectionDriver;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeInterruptPin;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeSPIConnectionDriver;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports\ADXL34xI2CTransport;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports\ADXL34xSPITransport;
use GeneralPurposeIO\Digital\DigitalOConnectionManager;
use GeneralPurposeIO\I2C\I2CConnectionManager;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use GeneralPurposeIO\SPI\SPIConnectionManager;
use Voyager\Config\Repository;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Deadlined;
use Voyager\Contracts\IOPools\MailHandler;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Voyager\IOPools\ResourceRegistry;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\Vessel\ControlPanel;

/*
| A Venusian app's core defines config() over the container's config repository;
| CircuitRegistry::conjure() calls it. A package suite has no core, so this
| stands in for it the same way.
*/
if (! function_exists('config')) {
    function config(array|string|null $key = null, mixed $default = null): mixed
    {
        $config = ControlPanel::getInstance()->make('config');

        return match (true) {
            is_null($key) => $config,
            is_array($key) => $config->set($key),
            default => $config->get($key, $default),
        };
    }
}

/**
 * The shared container as an app sets it up: config, the circuit catalog, and the three protocol managers, each with
 * a 'fake' driver.
 *
 * @return array{i2c: FakeI2CConnectionDriver, spi: FakeSPIConnectionDriver, digital: FakeDigitalIOConnectionDriver, app: ConfigPathVessel}
 */
function fakeBench(array $config = []): array
{
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('circuit', new CircuitRegistry);
    ControlPanel::setInstance($app);

    $bench = ['i2c' => new FakeI2CConnectionDriver, 'spi' => new FakeSPIConnectionDriver, 'digital' => new FakeDigitalIOConnectionDriver, 'app' => $app];
    $app->registerInstance('gpio.i2c', (new I2CConnectionManager($app))->extend('fake', fn () => $bench['i2c']));
    $app->registerInstance('gpio.spi', (new SPIConnectionManager($app))->extend('fake', fn () => $bench['spi']));
    $app->registerInstance('gpio.digital', (new DigitalOConnectionManager($app))->extend('fake', fn () => $bench['digital']));

    return $bench;
}

/**
 * An ADXL343 over I2C on a FakeADXLChip set up by $setup, booted unless told not to, with INT pins where given.
 *
 * @return array{ADXL343, FakeADXLChip}
 */
function overI2C(?Closure $setup = null, bool $boot = true, ?FakeInterruptPin $int1 = null, ?FakeInterruptPin $int2 = null): array
{
    $chip = new FakeADXLChip;
    $setup?->__invoke($chip);
    $int1 && $chip->attach(1, $int1->boundTo('gpio0'));
    $int2 && $chip->attach(2, $int2->boundTo('gpio0'));

    return [new ADXL343(new ADXL34xI2CTransport(new FakeADXLOnI2C($chip), $int1, $int2), boot_now: $boot), $chip];
}

/**
 * An ADXL345 over SPI on a FakeADXLChip.
 *
 * @return array{ADXL345, FakeADXLChip, FakeADXLOnSPI}
 */
function overSPI(?Closure $setup = null, bool $boot = true): array
{
    $chip = new FakeADXLChip;
    $setup?->__invoke($chip);
    $bus = new FakeADXLOnSPI($chip);

    return [new ADXL345(new ADXL34xSPITransport($bus), boot_now: $boot), $chip, $bus];
}

/**
 * A loop on the select backend, the way IOPools builds one, whose mail lands in $mail. The first delivery stops it:
 * a test waits on its mail, not on a moment. Five seconds with no mail stop it too, and the test then fails on the
 * mail it expected.
 *
 * @param  list<object>  $mail
 */
function testLoop(array &$mail): EventLoop
{
    $registry = new ResourceRegistry;
    $handler = new class($mail) implements MailHandler
    {
        public function __construct(private array &$mail) {}

        public function handOff(array $mail, LoopInterface $loop): void
        {
            array_push($this->mail, ...$mail);
            $loop->stop();
        }
    };

    $loop = new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend, 1_000_000), new GuzzlePromiseEngine, $handler);
    loopGuard($loop, $loop->at(5.0, fn () => $loop->stop()));

    return $loop;
}

/** The timer that stops a test loop after five seconds with no mail. Given one, it is kept for that loop. */
function loopGuard(EventLoop $loop, ?Deadlined $guard = null): ?Deadlined
{
    static $guards = new WeakMap;

    if (! is_null($guard)) {
        $guards[$loop] = $guard;
    }

    return $guards[$loop] ?? null;
}

pest()->afterEach(function (): void {
    ControlPanel::setInstance(null);
})->in(__DIR__);
