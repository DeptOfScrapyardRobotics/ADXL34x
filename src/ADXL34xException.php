<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use Throwable;

class ADXL34xException extends CircuitException
{
    public static function invalidChipId(int $read, int $expected): static
    {
        return new static(sprintf('ADXL34x DEVID reads 0x%02X where the chip has 0x%02X. Check the wiring, the address and the SPI mode.', $read, $expected));
    }

    public static function refused(string $what): static
    {
        return new static("ADXL34x {$what}: the bus did not take it. Check the chip's power, wiring and address.");
    }

    public static function busCannotSend(string $bus, Throwable $previous): static
    {
        return new static("ADXL34x cannot talk on its bus [{$bus}]: {$previous->getMessage()}", previous: $previous);
    }

    public static function noSample(float $rate_hz, int $waited_us): static
    {
        return new static(sprintf('ADXL34x took no sample within %.1f ms at %s Hz. Is it measuring?', $waited_us / 1000, $rate_hz));
    }

    public static function settingOutOfRange(string $field, float $value, float $least, float $most): static
    {
        return new static("ADXL34x {$field} takes {$least} to {$most}; got {$value}.");
    }

    public static function noSuchRate(float $hz): static
    {
        return new static("ADXL34x has no {$hz} Hz output data rate: 3200 Hz halved down to 0.10 Hz.");
    }

    public static function noSuchRange(int $g): static
    {
        return new static("ADXL34x reads ±2, ±4, ±8 or ±16 g; got {$g}.");
    }

    public static function supplyOutOfRange(float $volts): static
    {
        return new static("ADXL34x runs on 2.0 V to 3.6 V; a self-test cannot be judged at {$volts} V.");
    }

    public static function notConnected(string $protocol, string $driver, string|int $device): static
    {
        return new static("ADXL34x could not get a {$protocol} connection from driver [{$driver}] on device [{$device}].");
    }

    public static function spiClockOutOfRange(int $hz): static
    {
        return new static("ADXL34x SPI runs at 1 Hz to 5 MHz; got {$hz} Hz.");
    }

    public static function wrongSpiMode(string|int $device, int $mode): static
    {
        return new static("ADXL34x needs SPI mode 3, but bus {$device} was opened in mode {$mode}. A panel sharing it can run in mode 3 too.");
    }
}
