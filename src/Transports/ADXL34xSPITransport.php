<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xTiming;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\SPI\SPITransport;

/**
 * 4-wire SPI in mode 3. The register byte carries R/W in D7 and MB, more than one byte, in D6; chip select held low
 * through one read or write.
 */
class ADXL34xSPITransport extends ADXL34xTransport
{
    public function __construct(SPITransport $bus, ?DigitalInTransport $int1 = null, ?DigitalInTransport $int2 = null)
    {
        parent::__construct($bus, $int1, $int2);
    }

    protected function addressing(ADXL34xRegister $register, bool $read, int $length): string
    {
        return chr(($read ? 0x80 : 0) | ($length > 1 ? 0x40 : 0) | $register->value);
    }

    /**
     * Chip select going high pops the FIFO. Above 1.6 MHz the data sheets ask for 5 µs from the end of one read to the
     * start of the next, and the clock a bus runs at is its driver's to say, so the wait is always there: 160 µs over
     * a full FIFO.
     */
    protected function popFifo(Transaction $transaction): Transaction
    {
        return $transaction->wait(ADXL34xTiming::FIFO_POP->value);
    }
}
