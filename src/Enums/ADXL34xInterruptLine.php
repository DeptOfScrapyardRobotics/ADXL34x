<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** Which pin a function fires on: an INT_MAP bit, or FIFO_CTL's Trigger bit. 0 is INT1, 1 is INT2. */
enum ADXL34xInterruptLine: int
{
    case INT1 = 0;
    case INT2 = 1;

    /** 1 or 2, as the chip's pins are named. */
    public function number(): int
    {
        return $this->value + 1;
    }
}
