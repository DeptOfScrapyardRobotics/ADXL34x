<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;

/** DATA_FORMAT's Range field, D1:D0, Table 21 in both data sheets. */
enum ADXL34xRange: int
{
    case G2 = 0b00;
    case G4 = 0b01;
    case G8 = 0b10;
    case G16 = 0b11;

    /** The largest acceleration it reads, in g. */
    public function g(): int
    {
        return 2 << $this->value;
    }

    /** Bits in a sample at full resolution: 10 at ±2 g, one more each time the range doubles. */
    public function fullResolutionBits(): int
    {
        return 10 + $this->value;
    }

    /** g per count in 10-bit mode: 3.9 mg at ±2 g, doubling with the range. Full resolution is 3.9 mg at every range. */
    public function tenBitScale(): float
    {
        return ADXL34xStep::SAMPLE->size() * (1 << $this->value);
    }

    /** @throws ADXL34xException when the config names none of 2, 4, 8 and 16 */
    public static function fromG(int $g): self
    {
        foreach (self::cases() as $range) {
            if ($range->g() === $g) {
                return $range;
            }
        }

        throw ADXL34xException::noSuchRange($g);
    }
}
