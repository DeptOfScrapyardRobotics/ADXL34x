<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xCoupling;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * ACT_INACT_CTL (0x27). D7 ACT ac/dc, D6:D4 ACT_X, ACT_Y, ACT_Z enable, D3 INACT ac/dc, D2:D0 INACT_X, INACT_Y,
 * INACT_Z enable. Activity counts when any enabled axis is over its threshold; inactivity when all are under.
 */
readonly class ADXL34xActivityControl extends DataRegister
{
    public function __construct(
        public ADXL34xCoupling $activity_coupling = ADXL34xCoupling::DC,
        public bool $activity_x = false,
        public bool $activity_y = false,
        public bool $activity_z = false,
        public ADXL34xCoupling $inactivity_coupling = ADXL34xCoupling::DC,
        public bool $inactivity_x = false,
        public bool $inactivity_y = false,
        public bool $inactivity_z = false,
    ) {}

    public function toBits(): string
    {
        return sprintf(
            '%b%b%b%b%b%b%b%b',
            $this->activity_coupling->value, $this->activity_x, $this->activity_y, $this->activity_z,
            $this->inactivity_coupling->value, $this->inactivity_x, $this->inactivity_y, $this->inactivity_z,
        );
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            ADXL34xCoupling::from($byte >> 7 & 1), ($byte >> 6 & 1) === 1, ($byte >> 5 & 1) === 1, ($byte >> 4 & 1) === 1,
            ADXL34xCoupling::from($byte >> 3 & 1), ($byte >> 2 & 1) === 1, ($byte >> 1 & 1) === 1, ($byte & 1) === 1,
        );
    }

    public static function none(): static
    {
        return new static;
    }

    /** Every axis, both ways, with one coupling. */
    public static function allAxes(ADXL34xCoupling $coupling = ADXL34xCoupling::AC): static
    {
        return new static($coupling, true, true, true, $coupling, true, true, true);
    }
}
