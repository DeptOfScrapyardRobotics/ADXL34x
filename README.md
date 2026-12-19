# adxl34x

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/adxl34x.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/adxl34x)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/adxl34x.svg)](LICENSE)

Read ADXL343 and ADXL345 three-axis accelerometers from PHP over I2C or SPI, using the ScrapyardIO GPIO framework.

Describe the wiring in a config file, ask the circuit catalog for the chip, and call `measure()`. Every register read and write is one checked transaction. Each register has a typed class, and settings that span several registers, such as tap detection, are one value in g and milliseconds. The FIFO drains in one transaction, the self-test is judged against the data sheets' limits, and interrupts wake the event loop and arrive as mail.

## Requirements

- PHP 8.4, 8.5 or 8.6, thread-safe or not (8.4.27 or 8.5.12 at least, the framework's floor)
- A Venusian 0.12 application with the `scrapyard-io/framework` 0.12 components (`gpio/i2c` or `gpio/spi`, `gpio/digital` for the INT pins, `gpio/integrated-circuits`)
- An adapter for your hardware:
  - `microscrap/scrapyard-linux` (driver `native`) for a Raspberry Pi or other Linux board
  - `microscrap/scrapyard-ftdi` (driver `ftdi`) for FTDI boards such as the FT232H
- `venusian-voyager/io-pools` 0.12 to run interrupts on the event loop

## Installation

```bash
composer require dept-of-scrapyard-robotics/adxl34x
php computer vendor:publish --tag=adxl34x-config
```

The service provider is discovered automatically. It merges a wiring config for each chip under `circuits.adxl343` and `circuits.adxl345`, and registers both with the circuit catalog. Publishing writes `config/circuits/adxl343.php` and `adxl345.php`, each with `driver => 'none'` until you fill in your bench.

## Quick start

An ADXL343 on a Raspberry Pi's I2C bus 1, with INT1 on GPIO12:

```php
// config/circuits/adxl343.php
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'native',
            'device' => 1,
            'slave' => 0x53,
            'int1' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 12],
        ],
    ],
];
```

```php
$adxl = app('circuit')->conjure('adxl343');   // checked, set up and measuring

$reading = $adxl->measure();
$reading->z;                          // 0.99, in g
$reading->magnitude();                // 1.0 at rest
$reading->metersPerSecondSquared();   // ['x' => …, 'y' => …, 'z' => 9.71]
```

`measure()` is a single six-byte read: 0.4 ms on a Pi Zero 2 W's I2C bus.

An ADXL345 on an FT232H's SPI bus, chip select on D7, INT1 and INT2 on C0 and C1:

```php
// config/circuits/adxl345.php
return [
    'default_config' => 'spi',
    'configs' => [
        'spi' => [
            'driver' => 'ftdi',
            'device' => 'ft232h',
            'chip_select' => 3,
            'speed' => 5_000_000,
            'int1' => ['enabled' => true, 'driver' => 'ftdi', 'device' => 'ft232h', 'pin' => 4],
            'int2' => ['enabled' => true, 'driver' => 'ftdi', 'device' => 'ft232h', 'pin' => 5],
        ],
    ],
];
```

The chips answer only in SPI mode 3, so the bus opens in mode 3. Another chip sharing the bus must run in mode 3 too.

## Configuration

Each entry's keys are the factory's parameters, so `ADXL343::i2c(...)` and `ADXL345::spi(...)` take the same names.

| Key | Default | |
|---|---|---|
| `driver`, `device` | `'none'`, `''` | the bus |
| `slave` | `0x53` | I2C: `0x1D` with ALT ADDRESS high |
| `chip_select`, `speed` | `0`, `5_000_000` | SPI: the chip select, and its clock up to 5 MHz |
| `int1`, `int2` | not enabled | `enabled`, `driver`, `device`, `pin` |
| `range` | `2` | ±2, 4, 8 or 16 g |
| `rate` | `100` | output data rate in Hz, 0.10 to 3200 |
| `full_resolution` | `true` | 3.9 mg per count at every range |
| `low_power` | `false` | less current, more noise, at 12.5 to 400 Hz |
| `supply_volts` | `3.3` | VS, which the self-test limits scale with |

## Readings

```php
$adxl->measure();          // the newest sample
$adxl->awaitSample();      // the next sample taken after the call
$adxl->drain();            // everything in the FIFO, oldest first
```

A reading's `x`, `y` and `z` are in g. `metersPerSecondSquared()` multiplies by standard gravity, 9.80665 m/s². `relativeTo(CelestialBody::LUNA)` gives multiples of the Moon's surface gravity instead.

### The FIFO

```php
$adxl->setFifoControl(new ADXL34xFifoControl(ADXL34xFifoMode::STREAM, samples: 16));

// later: up to 32 samples, read in one transaction
foreach ($adxl->drain() as $reading) {
    // …
}
```

`STREAM` keeps the newest 32 samples, `FIFO` stops once it has 32, and `TRIGGER` keeps `samples` from before an event on its trigger line. `ADXL34xFifoControl::none()` bypasses it again.

### Self-test and calibration

```php
$test = $adxl->selfTest();   // about 0.75 s; every setting is put back
$test->passed();             // each axis within the data sheets' limits at supply_volts
$test->axes['z'];            // ['change' => 690.0, 'least' => 110.2, 'most' => 1286.2]

$offset = $adxl->calibrate(AxisOrientation::Z);   // held still, Z up: offsets so it reads 1 g
```

The 0 g output varies from part to part. On our benches both chips read about 0.9 g at rest with Z up, within the data sheets' limits, and 0.99 g after `calibrate()`.

## Settings

Each register has a getter and a setter taking a typed class:

```php
$adxl->setDataRate(ADXL34xDataRate::HZ_400);
$adxl->setRange(ADXL34xRange::G8);
$adxl->setBandwidthRate(new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_100, low_power: true));
$adxl->setPowerControl(new ADXL34xPowerControl(link: true, auto_sleep: true, measure: true));
$adxl->setMeasuring(false);   // standby
```

A setting that spans several registers is one value, in g, milliseconds and seconds, written in one transaction:

```php
$adxl->setTapDetection(new ADXL34xTapDetection(
    threshold_g: 3.0,
    duration_ms: 10,
    latency_ms: 50,     // with window_ms, a double tap
    window_ms: 250,
    axes: new ADXL34xTapAxes(z: true),
));

$adxl->setActivityDetection(new ADXL34xActivityDetection(
    activity_threshold_g: 0.5,
    inactivity_threshold_g: 0.2,
    inactivity_seconds: 5,
    control: ADXL34xActivityControl::allAxes(),
));

$adxl->setFreeFallDetection(new ADXL34xFreeFallDetection(threshold_g: 0.4, time_ms: 150));
$adxl->setOffset(new ADXL34xOffset(z: 0.094));
```

Each value is rounded to the register's step (62.5 mg for thresholds, 15.6 mg for offsets, 0.625 ms for tap duration, 1.25 ms for latency and window, 5 ms for free-fall time, 1 s for inactivity). A value that does not fit is refused.

## Interrupts

The chip has eight interrupt functions: `DATA_READY`, `SINGLE_TAP`, `DOUBLE_TAP`, `ACTIVITY`, `INACTIVITY`, `FREE_FALL`, `WATERMARK` and `OVERRUN`. Enable the ones you want, route them to a pin, and handle them:

```php
$adxl->interrupts()
    ->enable(ADXL34xInterruptFunction::DOUBLE_TAP, ADXL34xInterruptFunction::FREE_FALL)
    ->route(ADXL34xInterruptLine::INT2, ADXL34xInterruptFunction::FREE_FALL)
    ->on(ADXL34xInterruptFunction::DOUBLE_TAP, function (ADXL34xInterruptEvent $event): void {
        $event->status->tap_z;   // which axis tapped
    });

$events = $adxl->interrupts()->poll();      // check once, never wait
$events = $adxl->interrupts()->wait(500);   // block up to 500 ms
```

Each event has its `function`, the `line` it fired on, the edge's `timestamp_ns`, and the `status` of ACT_TAP_STATUS read with it. `DATA_READY`, `WATERMARK` and `OVERRUN` clear only once the samples are read, so the dispatcher reads them and the event carries them in `readings`.

A pin left out of the config still works: the dispatcher checks INT_SOURCE instead.

### On the event loop

```php
$adxl->interrupts()->enable(ADXL34xInterruptFunction::SINGLE_TAP)->attach(app('event-loop'));
```

A pin that can wake the loop, such as a Linux GPIO line, wakes it when it edges, and costs nothing while quiet. While a routed pin cannot (an FT232H pin, or no pin), a timer named `adxl343.sampler` checks every 10 ms. Every event is mailed as `adxl343.single_tap`, and a sketch receives it in `loop($mail)`. Name the dispatcher to tell chips apart: `$adxl->interrupts('left')` mails `left.single_tap`. `detach()` takes it off the loop.

## Errors

Everything throws `ADXL34xException`, which descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`:

- a device id other than `0xE5`, or a transaction the chip does not acknowledge: check its power, wiring and address
- no sample in time
- a setting, rate, range or supply out of range
- an SPI clock over 5 MHz, or a shared SPI bus in a mode other than 3

## Upgrading from 0.10

| 0.10 | 0.12 |
|---|---|
| `ADXL343\…` and `ADXL345\…` classes, one tree each | one set: `ADXL34xPowerControl`, `ADXL34xDataRate`, … |
| `acceleration()` in m/s², `raw()`, `x()`, `$adxl->x` | `measure()` in g; `metersPerSecondSquared()` on the reading |
| `acceleration(CelestialBody $body)` | `relativeTo(CelestialBody $body)` on the reading |
| `$adxl->fsr = …`, `data_rate`, `full_resolution`, `power_control`, … | `setRange()`, `setDataRate()`, `setFullResolution()`, `setPowerControl()`, … |
| `$adxl->tap_threshold = 0x30` and the other raw tap, activity and free-fall registers | `setTapDetection()`, `setActivityDetection()`, `setFreeFallDetection()` in g and ms |
| `getOffset()`, `setOffset([-6, -5, 6])` in counts | `offset()`, `setOffset(new ADXL34xOffset(…))` in g |
| `HZ12p5`, `SLEEP_8HZ` | `HZ_12_5`, `ADXL34xWakeup::HZ_8` |
| `link_mode` switched AUTO_SLEEP (bit 4) | `link` is bit 5, `auto_sleep` bit 4 |
| setting the data rate turned low-power mode off | `setDataRate()` keeps it |
| `interrupts()->every($loop, 0.01)`, `stop($loop)` | `attach($loop)`, `detach()`; wired pins wake the loop |

## Testing

```bash
composer install
vendor/bin/pest
```

The suite runs against a register model of the chip, fake buses and pins, and a real event loop, so it needs no hardware. Both chips were also exercised on hardware when the driver was rebuilt: an ADXL343 on a Raspberry Pi Zero 2 W's I2C bus with INT1 on GPIO12, and an ADXL345 on an FT232H's SPI bus with both INT pins wired.

## Security

See [SECURITY.md](SECURITY.md) for the support policy and how to report a vulnerability.

## License

MIT. See [LICENSE](LICENSE).
