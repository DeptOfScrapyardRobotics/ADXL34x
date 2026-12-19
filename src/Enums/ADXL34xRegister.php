<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

/** The register map, Table 19 in both data sheets (ADXL345 Rev. E, ADXL343 Rev. 0), the same on both chips. */
enum ADXL34xRegister: int
{
    case DEVID = 0x00;
    case THRESH_TAP = 0x1D;
    case OFSX = 0x1E;
    case OFSY = 0x1F;
    case OFSZ = 0x20;
    case DUR = 0x21;
    case LATENT = 0x22;
    case WINDOW = 0x23;
    case THRESH_ACT = 0x24;
    case THRESH_INACT = 0x25;
    case TIME_INACT = 0x26;
    case ACT_INACT_CTL = 0x27;
    case THRESH_FF = 0x28;
    case TIME_FF = 0x29;
    case TAP_AXES = 0x2A;
    case ACT_TAP_STATUS = 0x2B;
    case BW_RATE = 0x2C;
    case POWER_CTL = 0x2D;
    case INT_ENABLE = 0x2E;
    case INT_MAP = 0x2F;
    case INT_SOURCE = 0x30;
    case DATA_FORMAT = 0x31;
    case DATAX0 = 0x32;
    case DATAX1 = 0x33;
    case DATAY0 = 0x34;
    case DATAY1 = 0x35;
    case DATAZ0 = 0x36;
    case DATAZ1 = 0x37;
    case FIFO_CTL = 0x38;
    case FIFO_STATUS = 0x39;
}
