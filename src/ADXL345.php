<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xChip;

class ADXL345 extends ADXL34x
{
    public function chip(): ADXL34xChip
    {
        return ADXL34xChip::ADXL345;
    }
}
