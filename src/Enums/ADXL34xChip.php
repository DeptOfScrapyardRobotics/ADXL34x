<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL343;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL345;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34x;

/**
 * The two chips, by their circuit catalog slug. Their register maps, reset values, device id, scales and self-test
 * limits match line for line in the two data sheets; the ADXL343 is specified for a wider temperature range.
 */
enum ADXL34xChip: string
{
    case ADXL343 = 'adxl343';
    case ADXL345 = 'adxl345';

    /** @return class-string<ADXL34x> */
    public function class(): string
    {
        return match ($this) {
            self::ADXL343 => ADXL343::class,
            self::ADXL345 => ADXL345::class,
        };
    }

    /** DEVID: 0xE5 on both. */
    public function deviceId(): int
    {
        return 0xE5;
    }
}
