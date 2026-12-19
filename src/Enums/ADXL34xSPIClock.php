<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** SPI clock limits from the data sheets, in Hz. */
enum ADXL34xSPIClock: int
{
    /** The fastest clock the chips take. */
    case MAX_HZ = 5_000_000;
}
