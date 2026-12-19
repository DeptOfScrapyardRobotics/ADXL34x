<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\I2C\I2CTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;

/**
 * I2C: the register byte alone starts a read or a write, and the chip steps to the next register on each byte. A read
 * follows its register byte with a repeated START.
 */
class ADXL34xI2CTransport extends ADXL34xTransport
{
    public function __construct(I2CTransport $bus, ?DigitalInTransport $int1 = null, ?DigitalInTransport $int2 = null)
    {
        parent::__construct($bus, $int1, $int2);
    }

    protected function addressing(ADXL34xRegister $register, bool $read, int $length): string
    {
        return chr($register->value);
    }

    /** At I2C speeds the STOP and the next START take longer than the FIFO needs to pop. */
    protected function popFifo(Transaction $transaction): Transaction
    {
        return $transaction;
    }
}
