<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xDataRate;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * BW_RATE (0x2C), "Register 0x2C—BW_RATE" in both data sheets. D7:D5 reserved 0, D4 LOW_POWER, D3:D0 Rate.
 * Power-on is 0x0A: 100 Hz, normal power.
 */
readonly class ADXL34xBandwidthRate extends DataRegister
{
    public function __construct(
        public ADXL34xDataRate $rate = ADXL34xDataRate::HZ_100,
        /** Less current for somewhat more noise, at the rates ADXL34xDataRate::lowPowerSaves() names. */
        public bool $low_power = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('000%b%04b', $this->low_power, $this->rate->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(ADXL34xDataRate::from($byte & 0x0F), ($byte >> 4 & 1) === 1);
    }

    /** 100 Hz at normal power, as at power-on. */
    public static function none(): static
    {
        return new static;
    }
}
