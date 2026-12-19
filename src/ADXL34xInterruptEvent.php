<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapStatus;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use Voyager\Contracts\Signals\NamedSignal;

/**
 * One interrupt function that fired, mailed as <source>.<function>: adxl343.single_tap. $line is the pin INT_MAP
 * routes it to. $timestamp_ns is the wired pin's edge time, or hrtime(true) when INT_SOURCE was read for a polled
 * one. $status is ACT_TAP_STATUS read just before INT_SOURCE: the axes a tap or activity came from, and whether the
 * chip is asleep. DATA_READY, WATERMARK and OVERRUN carry the samples read to clear them, oldest first.
 */
final readonly class ADXL34xInterruptEvent implements NamedSignal
{
    /** @param  list<ADXL34xReading>  $readings */
    public function __construct(
        public string $source,
        public ADXL34xInterruptFunction $function,
        public ADXL34xInterruptLine $line,
        public int|float $timestamp_ns,
        public ADXL34xTapStatus $status,
        public array $readings = [],
    ) {}

    public function name(): string
    {
        return "{$this->source}.{$this->function->property()}";
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return [
            'source' => $this->source,
            'function' => $this->function->value,
            'line' => $this->line->value,
            'timestamp_ns' => $this->timestamp_ns,
            'status' => $this->status->toByte(),
            'readings' => array_map(fn (ADXL34xReading $reading): array => $reading->toArray(), $this->readings),
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            $data['source'],
            ADXL34xInterruptFunction::from($data['function']),
            ADXL34xInterruptLine::from($data['line']),
            $data['timestamp_ns'],
            ADXL34xTapStatus::fromByte($data['status']),
            array_map(fn (array $reading): ADXL34xReading => new ADXL34xReading(...$reading), $data['readings']),
        );
    }
}
