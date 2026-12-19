<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * FIFO_STATUS (0x39), read only. D7 FIFO_TRIG, D6 reserved 0, D5:D0 Entries. Entries counts the samples waiting:
 * up to 32 in the FIFO and one more at the output filter, so 33 at most.
 */
readonly class ADXL34xFifoStatus extends DataRegister
{
    public function __construct(
        public int $entries = 0,
        /** A trigger has fired in trigger mode. */
        public bool $triggered = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('%b0%06b', $this->triggered, $this->entries);
    }

    public static function fromByte(int $byte): static
    {
        return new static($byte & 0x3F, ($byte >> 7 & 1) === 1);
    }

    public static function none(): static
    {
        return new static;
    }
}
