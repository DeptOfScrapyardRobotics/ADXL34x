<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * One bit per interrupt function: INT_ENABLE (0x2E) says which fire, INT_SOURCE (0x30) which have. D7 DATA_READY,
 * D6 SINGLE_TAP, D5 DOUBLE_TAP, D4 Activity, D3 Inactivity, D2 FREE_FALL, D1 Watermark, D0 Overrun, in both data
 * sheets. INT_SOURCE reads 0x02 at power-on: FIFO_CTL's Samples field starts at 0, which sets Watermark at once.
 */
readonly class ADXL34xInterruptFunctions extends DataRegister
{
    public function __construct(
        public bool $data_ready = false,
        public bool $single_tap = false,
        public bool $double_tap = false,
        public bool $activity = false,
        public bool $inactivity = false,
        public bool $free_fall = false,
        public bool $watermark = false,
        public bool $overrun = false,
    ) {}

    public function toBits(): string
    {
        return implode('', array_map(fn (ADXL34xInterruptFunction $function): string => $this->has($function) ? '1' : '0', ADXL34xInterruptFunction::cases()));
    }

    public static function fromByte(int $byte): static
    {
        return static::of(...array_filter(ADXL34xInterruptFunction::cases(), fn (ADXL34xInterruptFunction $function): bool => ($byte & $function->mask()) !== 0));
    }

    public static function none(): static
    {
        return new static;
    }

    public static function of(ADXL34xInterruptFunction ...$functions): static
    {
        return new static(...array_fill_keys(array_map(fn (ADXL34xInterruptFunction $function): string => $function->property(), $functions), true));
    }

    public function has(ADXL34xInterruptFunction $function): bool
    {
        return $this->{$function->property()};
    }

    /** @return list<ADXL34xInterruptFunction> the functions whose bit is set, D7 first */
    public function functions(): array
    {
        return array_values(array_filter(ADXL34xInterruptFunction::cases(), fn (ADXL34xInterruptFunction $function): bool => $this->has($function)));
    }

    public function with(ADXL34xInterruptFunction $function, bool $set = true): static
    {
        return new static(...[...get_object_vars($this), $function->property() => $set]);
    }
}
