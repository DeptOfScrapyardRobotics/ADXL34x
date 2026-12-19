<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * INT_MAP (0x2F): the pin each function fires on, a clear bit for INT1 and a set bit for INT2, in INT_ENABLE's bit
 * order. Power-on is 0x00: everything on INT1.
 */
readonly class ADXL34xInterruptMap extends DataRegister
{
    public function __construct(
        public ADXL34xInterruptLine $data_ready = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $single_tap = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $double_tap = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $activity = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $inactivity = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $free_fall = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $watermark = ADXL34xInterruptLine::INT1,
        public ADXL34xInterruptLine $overrun = ADXL34xInterruptLine::INT1,
    ) {}

    public function lineFor(ADXL34xInterruptFunction $function): ADXL34xInterruptLine
    {
        return $this->{$function->property()};
    }

    public function toBits(): string
    {
        return implode('', array_map(fn (ADXL34xInterruptFunction $function): string => (string) $this->lineFor($function)->value, ADXL34xInterruptFunction::cases()));
    }

    public static function fromByte(int $byte): static
    {
        $lines = [];

        foreach (ADXL34xInterruptFunction::cases() as $function) {
            $lines[$function->property()] = ADXL34xInterruptLine::from(($byte & $function->mask()) === 0 ? 0 : 1);
        }

        return new static(...$lines);
    }

    /** Everything on INT1, as at power-on. */
    public static function none(): static
    {
        return new static;
    }

    /** Each function given on INT2, the rest on INT1. */
    public static function onInt2(ADXL34xInterruptFunction ...$functions): static
    {
        return new static(...array_fill_keys(array_map(fn (ADXL34xInterruptFunction $function): string => $function->property(), $functions), ADXL34xInterruptLine::INT2));
    }

    public function with(ADXL34xInterruptFunction $function, ADXL34xInterruptLine $line): static
    {
        return new static(...[...get_object_vars($this), $function->property() => $line]);
    }
}
