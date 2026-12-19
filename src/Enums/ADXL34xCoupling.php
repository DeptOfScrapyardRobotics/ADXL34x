<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/**
 * ACT_INACT_CTL's ACT ac/dc and INACT ac/dc bits. DC compares each reading with the threshold; AC compares the change
 * since detection started, so the chip's resting tilt does not count.
 */
enum ADXL34xCoupling: int
{
    case DC = 0;
    case AC = 1;
}
