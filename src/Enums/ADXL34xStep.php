<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;

/** The size of one count in each register that holds a measure, from the register descriptions in the data sheets. */
enum ADXL34xStep: string
{
    /** A sample at full resolution, or at ±2 g in 10-bit mode: 3.9 mg. */
    case SAMPLE = 'sample';
    /** THRESH_TAP, THRESH_ACT, THRESH_INACT and THRESH_FF: 62.5 mg, unsigned. */
    case THRESHOLD = 'threshold';
    /** OFSX, OFSY and OFSZ: 15.6 mg, two's complement. */
    case OFFSET = 'offset';
    /** DUR: 625 µs. */
    case TAP_DURATION = 'tap_duration';
    /** LATENT and WINDOW: 1.25 ms. */
    case TAP_GAP = 'tap_gap';
    /** TIME_FF: 5 ms. */
    case FREE_FALL_TIME = 'free_fall_time';
    /** TIME_INACT: 1 s. */
    case INACTIVITY_TIME = 'inactivity_time';

    /** One count, in g for the accelerations, ms for the tap and free-fall times, s for the inactivity time. */
    public function size(): float
    {
        return match ($this) {
            self::SAMPLE => 0.0039,
            self::THRESHOLD => 0.0625,
            self::OFFSET => 0.0156,
            self::TAP_DURATION => 0.625,
            self::TAP_GAP => 1.25,
            self::FREE_FALL_TIME => 5.0,
            self::INACTIVITY_TIME => 1.0,
        };
    }

    /**
     * The register's count nearest $value.
     *
     * @throws ADXL34xException when it falls outside the register: 0 to 255, or -128 to 127 for an offset
     */
    public function counts(float $value, string $field): int
    {
        [$least, $most] = $this === self::OFFSET ? [-128, 127] : [0, 255];
        $counts = (int) round($value / $this->size());

        if ($counts < $least || $counts > $most) {
            throw ADXL34xException::settingOutOfRange($field, $value, $least * $this->size(), $most * $this->size());
        }

        return $counts;
    }

    public function value(int $counts): float
    {
        return $counts * $this->size();
    }
}
