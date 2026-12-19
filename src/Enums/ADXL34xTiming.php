<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** The waits the data sheets give, in microseconds. */
enum ADXL34xTiming: int
{
    /** Between the end of one FIFO read and the next, so the FIFO has popped: 5 µs. */
    case FIFO_POP = 5;

    /** Turn-on and wake-up take one sample period plus 1.1 ms. */
    case TURN_ON_EXTRA = 1_100;

    /** How often a wait for a fresh sample reads INT_SOURCE. */
    case POLL = 500;
}
