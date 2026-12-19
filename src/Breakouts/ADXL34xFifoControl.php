<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xFifoMode;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * FIFO_CTL (0x38). D7:D6 FIFO_MODE, D5 Trigger, D4:D0 Samples. In FIFO and stream mode, Samples is the count that
 * sets Watermark; in trigger mode, how many samples before the trigger are kept (Table 23). A Samples of 0 sets
 * Watermark at once, whatever the mode.
 */
readonly class ADXL34xFifoControl extends DataRegister
{
    /** @throws ADXL34xException when $samples is outside 0 to 31 */
    public function __construct(
        public ADXL34xFifoMode $mode = ADXL34xFifoMode::BYPASS,
        public int $samples = 0,
        /** The pin whose function triggers trigger mode. */
        public ADXL34xInterruptLine $trigger = ADXL34xInterruptLine::INT1,
    ) {
        if ($samples < 0 || $samples > 31) {
            throw ADXL34xException::settingOutOfRange('fifo samples', $samples, 0, 31);
        }
    }

    public function toBits(): string
    {
        return sprintf('%02b%b%05b', $this->mode->value, $this->trigger->value, $this->samples);
    }

    public static function fromByte(int $byte): static
    {
        return new static(ADXL34xFifoMode::from($byte >> 6), $byte & 0x1F, ADXL34xInterruptLine::from($byte >> 5 & 1));
    }

    /** Bypass, as at power-on. */
    public static function none(): static
    {
        return new static;
    }
}
