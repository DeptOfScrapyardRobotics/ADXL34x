<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Concerns;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xBandwidthRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xDataFormat;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xDataRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xI2CAddress;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRange;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xSPIClock;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports\ADXL34xI2CTransport;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports\ADXL34xSPITransport;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\SPI\SPIMode;
use Voyager\Vessel\ControlPanel;

/**
 * The i2c() and spi() factories the circuit catalog calls. Their parameters are the keys of a
 * config/circuits/adxl343.php or adxl345.php entry, so app('circuit')->conjure('adxl343') builds a wired, booted chip
 * from the app's config alone. A bus or pin device that is not connected yet is connected here; one the app already
 * connected is shared as it is. The bus is connected before the INT pins, so pins on an FT232H ride its context.
 */
trait ConjuresADXL34x
{
    /**
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $int1
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $int2
     * @param  int  $range  ±g: 2, 4, 8 or 16
     * @param  float  $rate  output data rate in Hz, 3200 halved down to 0.10
     */
    public static function i2c(
        string $driver,
        string|int $device,
        int $slave = ADXL34xI2CAddress::SDO_GROUNDED->value,
        array $int1 = [],
        array $int2 = [],
        int $range = 2,
        float $rate = 100,
        bool $full_resolution = true,
        bool $low_power = false,
        float $supply_volts = 3.3,
        bool $boot_now = true,
    ): static {
        $bus = ControlPanel::getInstance()->make('gpio.i2c')->driver($driver);
        $i2c = $bus->device($device, $slave) ?? $bus->connectTo($device)->register()->device($device, $slave);

        if (is_null($i2c)) {
            throw ADXL34xException::notConnected('I2C', $driver, $device);
        }

        return new static(
            new ADXL34xI2CTransport($i2c, static::line($int1), static::line($int2)),
            new ADXL34xDataFormat(ADXL34xRange::fromG($range), $full_resolution),
            new ADXL34xBandwidthRate(ADXL34xDataRate::fromHz($rate), $low_power),
            $supply_volts,
            $boot_now,
        );
    }

    /**
     * Opens the bus in mode 3 (CPOL 1, CPHA 1, the only mode the chips answer in) when it is not connected yet, and
     * clocks this chip select at $speed whatever the bus runs at. A bus the app opened in another mode is refused: the
     * chip would answer garbage. A panel sharing the bus can run in mode 3 too.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $int1
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $int2
     * @param  int  $range  ±g: 2, 4, 8 or 16
     * @param  float  $rate  output data rate in Hz, 3200 halved down to 0.10
     */
    public static function spi(
        string $driver,
        string|int $device,
        int $chip_select = 0,
        int $speed = ADXL34xSPIClock::MAX_HZ->value,
        array $int1 = [],
        array $int2 = [],
        int $range = 2,
        float $rate = 100,
        bool $full_resolution = true,
        bool $low_power = false,
        float $supply_volts = 3.3,
        bool $boot_now = true,
    ): static {
        if ($speed < 1 || $speed > ADXL34xSPIClock::MAX_HZ->value) {
            throw ADXL34xException::spiClockOutOfRange($speed);
        }

        $bus = ControlPanel::getInstance()->make('gpio.spi')->driver($driver);
        $spi = $bus->device($device, $chip_select)
            ?? $bus->connectTo($device)->mode(SPIMode::MODE_3)->speed($speed)->register()->device($device, $chip_select);

        if (is_null($spi)) {
            throw ADXL34xException::notConnected('SPI', $driver, $device);
        }

        $mode = $bus->settingsOf($device)?->mode;

        if (! is_null($mode) && $mode !== SPIMode::MODE_3) {
            throw ADXL34xException::wrongSpiMode($device, $mode->value);
        }

        $spi->speed($speed);

        return new static(
            new ADXL34xSPITransport($spi, static::line($int1), static::line($int2)),
            new ADXL34xDataFormat(ADXL34xRange::fromG($range), $full_resolution),
            new ADXL34xBandwidthRate(ADXL34xDataRate::fromHz($rate), $low_power),
            $supply_volts,
            $boot_now,
        );
    }

    /**
     * One INT pin, or null when its config is not enabled. The chip drives the pin both ways, so it takes no bias.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $line
     */
    protected static function line(array $line): ?DigitalInTransport
    {
        if (! ($line['enabled'] ?? false)) {
            return null;
        }

        $pins = ControlPanel::getInstance()->make('gpio.digital')->driver($line['driver']);
        $pin = $pins->input($line['device'], $line['pin'])
            ?? $pins->connectTo($line['device'])->register()->input($line['device'], $line['pin']);

        return $pin ?? throw ADXL34xException::notConnected('DigitalIO', $line['driver'], $line['device']);
    }
}
