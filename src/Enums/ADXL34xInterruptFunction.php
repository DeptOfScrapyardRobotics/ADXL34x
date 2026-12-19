<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** One interrupt function, backed by its bit in INT_ENABLE, INT_MAP and INT_SOURCE. */
enum ADXL34xInterruptFunction: int
{
    case DATA_READY = 7;
    case SINGLE_TAP = 6;
    case DOUBLE_TAP = 5;
    case ACTIVITY = 4;
    case INACTIVITY = 3;
    case FREE_FALL = 2;
    case WATERMARK = 1;
    case OVERRUN = 0;

    /** The breakout field that carries this function's bit, and the last part of its mail's name. */
    public function property(): string
    {
        return strtolower($this->name);
    }

    public function mask(): int
    {
        return 1 << $this->value;
    }
}
