<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRange;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xStep;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/**
 * DATA_FORMAT (0x31), "Register 0x31—DATA_FORMAT" in both data sheets. D7 SELF_TEST, D6 SPI (3-wire), D5 INT_INVERT,
 * D4 reserved 0, D3 FULL_RES, D2 Justify, D1:D0 Range. Power-on is 0x00: ±2 g, 10-bit, right-justified.
 */
readonly class ADXL34xDataFormat extends DataRegister
{
    public function __construct(
        public ADXL34xRange $range = ADXL34xRange::G2,
        /** 3.9 mg per count at every range; clear is 10 bits whatever the range. */
        public bool $full_resolution = false,
        /** The sample's top bit in the data register's top bit; clear is right-justified, sign-extended. */
        public bool $left_justified = false,
        /** INT1 and INT2 rest high and pull low when a function fires. */
        public bool $interrupts_active_low = false,
        /** SDI carries data both ways and SDO is unused. */
        public bool $three_wire_spi = false,
        /** The self-test force on the sensor. */
        public bool $self_test = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('%b%b%b0%b%b%02b', $this->self_test, $this->three_wire_spi, $this->interrupts_active_low, $this->full_resolution, $this->left_justified, $this->range->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            range: ADXL34xRange::from($byte & 0b11),
            full_resolution: ($byte >> 3 & 1) === 1,
            left_justified: ($byte >> 2 & 1) === 1,
            interrupts_active_low: ($byte >> 5 & 1) === 1,
            three_wire_spi: ($byte >> 6 & 1) === 1,
            self_test: ($byte >> 7 & 1) === 1,
        );
    }

    /** As at power-on. */
    public static function none(): static
    {
        return new static;
    }

    /** g per count. */
    public function scale(): float
    {
        return $this->full_resolution ? ADXL34xStep::SAMPLE->size() : $this->range->tenBitScale();
    }

    /** Bits in a sample: 10, or at full resolution 10 to 13 with the range. */
    public function bits(): int
    {
        return $this->full_resolution ? $this->range->fullResolutionBits() : 10;
    }

    /** One axis's two data bytes, low first, as a signed count. */
    public function counts(int $low, int $high): int
    {
        $word = $high << 8 | $low;
        $signed = $word >= 0x8000 ? $word - 0x10000 : $word;

        return $this->left_justified ? $signed >> (16 - $this->bits()) : $signed;
    }

    public function withRange(ADXL34xRange $range): static
    {
        return new static($range, $this->full_resolution, $this->left_justified, $this->interrupts_active_low, $this->three_wire_spi, $this->self_test);
    }

    public function withFullResolution(bool $full_resolution): static
    {
        return new static($this->range, $full_resolution, $this->left_justified, $this->interrupts_active_low, $this->three_wire_spi, $this->self_test);
    }

    public function withInterruptsActiveLow(bool $active_low): static
    {
        return new static($this->range, $this->full_resolution, $this->left_justified, $active_low, $this->three_wire_spi, $this->self_test);
    }

    public function withSelfTest(bool $self_test): static
    {
        return new static($this->range, $this->full_resolution, $this->left_justified, $this->interrupts_active_low, $this->three_wire_spi, $self_test);
    }
}
