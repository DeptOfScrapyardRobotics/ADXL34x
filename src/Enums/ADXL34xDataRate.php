<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;

/**
 * The output data rate: BW_RATE's Rate field, D3:D0, Table 7 in the data sheets. Each code halves the rate of the one
 * above it, from 3200 Hz; the bandwidth is half the rate. Power-on is 100 Hz.
 */
enum ADXL34xDataRate: int
{
    case HZ_3200 = 0b1111;
    case HZ_1600 = 0b1110;
    case HZ_800 = 0b1101;
    case HZ_400 = 0b1100;
    case HZ_200 = 0b1011;
    case HZ_100 = 0b1010;
    case HZ_50 = 0b1001;
    case HZ_25 = 0b1000;
    case HZ_12_5 = 0b0111;
    case HZ_6_25 = 0b0110;
    case HZ_3_13 = 0b0101;
    case HZ_1_56 = 0b0100;
    case HZ_0_78 = 0b0011;
    case HZ_0_39 = 0b0010;
    case HZ_0_20 = 0b0001;
    case HZ_0_10 = 0b0000;

    /** The rate itself: 3200 Hz halved once for each code below 0b1111. The data sheets round it to two places. */
    public function hz(): float
    {
        return 3200 / 2 ** (15 - $this->value);
    }

    /** One sample period in microseconds, rounded up. */
    public function periodMicroseconds(): int
    {
        return (int) ceil(1e6 / $this->hz());
    }

    /** Whether the LOW_POWER bit draws less current at this rate: 12.5 Hz to 400 Hz, Table 8. Elsewhere it only adds noise. */
    public function lowPowerSaves(): bool
    {
        return $this->value >= self::HZ_12_5->value && $this->value <= self::HZ_400->value;
    }

    /** Whether self-test gives results inside the data sheet's limits here: 100 Hz to 800 Hz, or 3200 Hz. */
    public function selfTests(): bool
    {
        return ($this->value >= self::HZ_100->value && $this->value <= self::HZ_800->value) || $this === self::HZ_3200;
    }

    /**
     * The rate a config names in Hz: 100, 12.5, or as the data sheets round it, 3.13 or 0.10.
     *
     * @throws ADXL34xException when no rate is within 1 percent of it, or rounds to it
     */
    public static function fromHz(float $hz): self
    {
        foreach (self::cases() as $rate) {
            if (abs($rate->hz() - $hz) <= $rate->hz() / 100 || round($rate->hz(), 2) === round($hz, 2)) {
                return $rate;
            }
        }

        throw ADXL34xException::noSuchRate($hz);
    }
}
