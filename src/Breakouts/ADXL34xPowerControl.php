<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xWakeup;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * POWER_CTL (0x2D), "Register 0x2D—POWER_CTL" in both data sheets. D7:D6 reserved 0, D5 Link, D4 AUTO_SLEEP,
 * D3 Measure, D2 Sleep, D1:D0 Wakeup. Power-on is 0x00: standby.
 */
readonly class ADXL34xPowerControl extends DataRegister
{
    public function __construct(
        /** Activity waits for inactivity and the reverse, so each fires once per change. */
        public bool $link = false,
        /** Sleep after inactivity, wake on activity; needs Link. */
        public bool $auto_sleep = false,
        /** Measuring; clear is standby. */
        public bool $measure = false,
        public bool $sleep = false,
        public ADXL34xWakeup $wakeup = ADXL34xWakeup::HZ_8,
    ) {}

    public function toBits(): string
    {
        return sprintf('00%b%b%b%b%02b', $this->link, $this->auto_sleep, $this->measure, $this->sleep, $this->wakeup->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            link: ($byte >> 5 & 1) === 1,
            auto_sleep: ($byte >> 4 & 1) === 1,
            measure: ($byte >> 3 & 1) === 1,
            sleep: ($byte >> 2 & 1) === 1,
            wakeup: ADXL34xWakeup::from($byte & 0b11),
        );
    }

    /** Standby, as at power-on. */
    public static function none(): static
    {
        return new static;
    }

    /** Measuring, nothing else. */
    public static function measuring(): static
    {
        return new static(measure: true);
    }

    public function withMeasure(bool $measure): static
    {
        return new static($this->link, $this->auto_sleep, $measure, $this->sleep, $this->wakeup);
    }
}
