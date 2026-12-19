<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * ACT_TAP_STATUS (0x2B), read only. D7 reserved 0, D6:D4 ACT_X, ACT_Y, ACT_Z source, D3 Asleep, D2:D0 TAP_X, TAP_Y,
 * TAP_Z source. The axes that took part in the last tap or activity. The sources are overwritten, never cleared, so
 * the data sheets ask for it to be read before INT_SOURCE.
 */
readonly class ADXL34xTapStatus extends DataRegister
{
    public function __construct(
        public bool $activity_x = false,
        public bool $activity_y = false,
        public bool $activity_z = false,
        public bool $asleep = false,
        public bool $tap_x = false,
        public bool $tap_y = false,
        public bool $tap_z = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('0%b%b%b%b%b%b%b', $this->activity_x, $this->activity_y, $this->activity_z, $this->asleep, $this->tap_x, $this->tap_y, $this->tap_z);
    }

    public static function fromByte(int $byte): static
    {
        return new static(...array_map(fn (int $bit): bool => ($byte >> $bit & 1) === 1, [6, 5, 4, 3, 2, 1, 0]));
    }

    public static function none(): static
    {
        return new static;
    }
}
