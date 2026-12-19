<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** POWER_CTL's Wakeup field, D1:D0, Table 20 in both data sheets: how often the chip reads while asleep. */
enum ADXL34xWakeup: int
{
    case HZ_8 = 0b00;
    case HZ_4 = 0b01;
    case HZ_2 = 0b10;
    case HZ_1 = 0b11;

    public function hz(): int
    {
        return 8 >> $this->value;
    }
}
