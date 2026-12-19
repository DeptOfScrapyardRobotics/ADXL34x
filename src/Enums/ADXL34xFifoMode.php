<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** FIFO_CTL's FIFO_MODE field, D7:D6, Table 22 in both data sheets. */
enum ADXL34xFifoMode: int
{
    /** No FIFO: the data registers hold the latest sample. */
    case BYPASS = 0b00;
    /** Collects up to 32 samples, then stops until some are read. */
    case FIFO = 0b01;
    /** Holds the last 32 samples, the oldest overwritten. */
    case STREAM = 0b10;
    /** Holds the samples before a trigger on the Trigger line, then fills and stops. */
    case TRIGGER = 0b11;
}
