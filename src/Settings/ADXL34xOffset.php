<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xStep;

/**
 * OFSX, OFSY and OFSZ (0x1E to 0x20): what the chip adds to each axis before it reports it, in g. Each is a two's
 * complement byte of 15.6 mg, so ±2 g; a value given is kept at the nearest step.
 */
final readonly class ADXL34xOffset implements ADXL34xSetting
{
    public float $x;

    public float $y;

    public float $z;

    /** @throws ADXL34xException when an axis is beyond ±1.98 g */
    public function __construct(float $x = 0.0, float $y = 0.0, float $z = 0.0)
    {
        $this->x = ADXL34xStep::OFFSET->value(ADXL34xStep::OFFSET->counts($x, 'x offset'));
        $this->y = ADXL34xStep::OFFSET->value(ADXL34xStep::OFFSET->counts($y, 'y offset'));
        $this->z = ADXL34xStep::OFFSET->value(ADXL34xStep::OFFSET->counts($z, 'z offset'));
    }

    public static function runs(): array
    {
        return [[ADXL34xRegister::OFSX, 3]];
    }

    public static function fromRuns(array $bytes): static
    {
        $counts = array_values(unpack('c3', $bytes[0]));

        return new static(...array_map(fn (int $count): float => ADXL34xStep::OFFSET->value($count), $counts));
    }

    public function toRuns(): array
    {
        $counts = array_map(fn (float $g): int => ADXL34xStep::OFFSET->counts($g, 'offset'), [$this->x, $this->y, $this->z]);

        return [[ADXL34xRegister::OFSX, pack('c3', ...$counts)]];
    }

    /** This offset moved by a change in g on each axis. */
    public function plus(float $x, float $y, float $z): static
    {
        $clamp = fn (float $g): float => max(-128 * ADXL34xStep::OFFSET->size(), min(127 * ADXL34xStep::OFFSET->size(), $g));

        return new static($clamp($this->x + $x), $clamp($this->y + $y), $clamp($this->z + $z));
    }
}
