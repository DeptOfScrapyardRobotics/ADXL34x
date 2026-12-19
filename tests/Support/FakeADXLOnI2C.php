<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support;

use GeneralPurposeIO\Contracts\NutsAndBolts\SegmentKind;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transacts;
use GeneralPurposeIO\I2C\I2CTransport;

/**
 * The chip at its I2C address. A transaction's first byte after a START or a release is the register pointer, the
 * rest are written from it on; a read takes bytes from the pointer on.
 */
final class FakeADXLOnI2C extends I2CTransport implements Transacts
{
    public function __construct(public readonly FakeADXLChip $chip, int $address = 0x53)
    {
        parent::__construct($address);
    }

    public function transact(Transaction $transaction): TransactionOutcome
    {
        $this->chip->begin();

        if (! $this->chip->present) {
            return TransactionOutcome::refused(0);
        }

        $pointer = null;
        $reads = [];

        foreach ($transaction->segments() as $segment) {
            match ($segment->kind) {
                SegmentKind::WRITE => $pointer = $this->written($pointer, $segment->bytes),
                SegmentKind::READ => [$reads[], $pointer] = [$this->chip->read($pointer, $segment->length), $pointer + $segment->length],
                SegmentKind::RELEASE => $pointer = null,
                SegmentKind::WAIT => $this->chip->log("wait {$segment->microseconds}"),
            };
        }

        return TransactionOutcome::completed($reads);
    }

    public function handle(): string
    {
        return 'fake';
    }

    public function probe(): bool
    {
        return $this->chip->present;
    }

    public function read(int $len): array|false
    {
        return false;
    }

    public function write(array|string $data): int
    {
        return -1;
    }

    public function writeRead(array|string $bytes_to_write, int $bytes_to_read): array|false
    {
        return false;
    }

    public function bulkWrite(array|string $messages): array|false
    {
        return false;
    }

    protected function release(): void {}

    private function written(?int $pointer, string $bytes): int
    {
        if (is_null($pointer)) {
            [$pointer, $bytes] = [ord($bytes[0]), substr($bytes, 1)];
        }

        if ($bytes !== '') {
            $this->chip->write($pointer, $bytes);
        }

        return $pointer + strlen($bytes);
    }
}
