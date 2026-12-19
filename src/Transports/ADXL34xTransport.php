<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports;

use Closure;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\I2C\I2CTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\Contracts\SPI\SPITransport;
use GeneralPurposeIO\NutsAndBolts\TransactionRunner;

/**
 * The chip's registers over its bus, and its INT pins. Every call is one checked transaction: a read is the register
 * then the bytes from it, a write the register then its bytes, and several of either are one transaction with the
 * bus released between them. Inside batch(), writes wait and go with the next read, or at the batch's end.
 */
abstract class ADXL34xTransport
{
    private ?Transaction $batch = null;

    /** @var list<string> what the batch holds, for a refusal to name */
    private array $batched = [];

    public function __construct(
        protected readonly I2CTransport|SPITransport $bus,
        protected readonly ?DigitalInTransport $int1 = null,
        protected readonly ?DigitalInTransport $int2 = null,
    ) {}

    /** The register byte that starts a read or a write of $length bytes. */
    abstract protected function addressing(ADXL34xRegister $register, bool $read, int $length): string;

    /** What goes between two FIFO reads, after the bus is released, so the FIFO has popped before the next. */
    abstract protected function popFifo(Transaction $transaction): Transaction;

    public function bus(): I2CTransport|SPITransport
    {
        return $this->bus;
    }

    /** The input wired to INT1 or INT2, or null when that pin is not wired. */
    public function interruptPin(ADXL34xInterruptLine $line): ?DigitalInTransport
    {
        return $line === ADXL34xInterruptLine::INT1 ? $this->int1 : $this->int2;
    }

    /** @throws ADXL34xException when the bus does not take it */
    public function read(ADXL34xRegister $register, int $length = 1): string
    {
        return $this->reads([[$register, $length]])[0];
    }

    /**
     * @param  list<array{ADXL34xRegister, int}>  $runs  each read's first register and length
     * @return list<string> one string per run
     *
     * @throws ADXL34xException when the bus does not take it
     */
    public function reads(array $runs): array
    {
        $transaction = $this->batch ?? new Transaction;
        $what = implode(', then ', [...$this->batched, 'read of '.implode(', ', array_map(fn (array $run): string => $run[0]->name, $runs))]);

        foreach ($runs as [$register, $length]) {
            $this->separate($transaction)->write($this->addressing($register, true, $length))->read($length);
        }

        if (! is_null($this->batch)) {
            [$this->batch, $this->batched] = [new Transaction, []];
        }

        return $this->run($transaction, $what)->reads;
    }

    /** @throws ADXL34xException when the bus does not take it */
    public function write(ADXL34xRegister $register, string $bytes): void
    {
        $this->writes([[$register, $bytes]]);
    }

    /**
     * @param  list<array{ADXL34xRegister, string}>  $runs  each write's first register and its bytes
     *
     * @throws ADXL34xException when the bus does not take it
     */
    public function writes(array $runs): void
    {
        $transaction = $this->batch ?? new Transaction;

        foreach ($runs as [$register, $bytes]) {
            $this->separate($transaction)->write($this->addressing($register, false, strlen($bytes)).$bytes);
        }

        $what = 'write of '.implode(', ', array_map(fn (array $run): string => $run[0]->name, $runs));

        if (is_null($this->batch)) {
            $this->run($transaction, $what);

            return;
        }

        $this->batched[] = $what;
    }

    /**
     * Runs $body with every write it makes held back, and sends them with the first read it makes, or at its end. The
     * batch is one transaction per read, so a boot sequence is a handful.
     *
     * @template T
     *
     * @param  Closure(): T  $body
     * @return T
     *
     * @throws ADXL34xException when the bus does not take it
     */
    public function batch(Closure $body): mixed
    {
        if (! is_null($this->batch)) {
            return $body();
        }

        [$this->batch, $this->batched] = [new Transaction, []];

        try {
            $result = $body();
            $pending = $this->batch;
            $what = implode(', then ', $this->batched);
        } finally {
            [$this->batch, $this->batched] = [null, []];
        }

        if (! $pending->isEmpty()) {
            $this->run($pending, $what);
        }

        return $result;
    }

    /**
     * $entries FIFO entries, oldest first, six bytes each, in one transaction: each a burst read of DATAX0 to DATAZ1,
     * which pops the FIFO once the bus is released.
     *
     * @return list<string>
     *
     * @throws ADXL34xException when the bus does not take it
     */
    public function drain(int $entries): array
    {
        if ($entries < 1) {
            return [];
        }

        $transaction = new Transaction;

        for ($entry = 0; $entry < $entries; $entry++) {
            if ($entry > 0) {
                $this->popFifo($transaction->release());
            }

            $transaction->write($this->addressing(ADXL34xRegister::DATAX0, true, 6))->read(6);
        }

        return $this->run($transaction, "read of {$entries} FIFO entries")->reads;
    }

    /** Releases the INT pins. The bus connection belongs to its driver and stays open. */
    public function close(): void
    {
        $this->int1?->close();
        $this->int2?->close();
    }

    /** A transaction that already holds a conversation releases the bus before the next. */
    private function separate(Transaction $transaction): Transaction
    {
        return $transaction->isEmpty() ? $transaction : $transaction->release();
    }

    private function run(Transaction $transaction, string $what): TransactionOutcome
    {
        try {
            $outcome = TransactionRunner::run($this->bus, $transaction);
        } catch (GPIOLevelException $refusal) {
            throw ADXL34xException::busCannotSend($this->bus::class, $refusal);
        }

        return $outcome->completed ? $outcome : throw ADXL34xException::refused($what);
    }
}
