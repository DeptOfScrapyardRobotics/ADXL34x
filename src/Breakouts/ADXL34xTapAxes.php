<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** TAP_AXES (0x2A). D7:D4 reserved 0, D3 Suppress, D2 TAP_X enable, D1 TAP_Y enable, D0 TAP_Z enable. */
readonly class ADXL34xTapAxes extends DataRegister
{
    public function __construct(
        public bool $x = false,
        public bool $y = false,
        public bool $z = false,
        /** A double tap does not count when the reading stays over the threshold between the taps. */
        public bool $suppress = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('0000%b%b%b%b', $this->suppress, $this->x, $this->y, $this->z);
    }

    public static function fromByte(int $byte): static
    {
        return new static(($byte >> 2 & 1) === 1, ($byte >> 1 & 1) === 1, ($byte & 1) === 1, ($byte >> 3 & 1) === 1);
    }

    public static function none(): static
    {
        return new static;
    }
}
