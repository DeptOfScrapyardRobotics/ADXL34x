<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support;

use GeneralPurposeIO\Contracts\NutsAndBolts\SegmentKind;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transacts;
use GeneralPurposeIO\SPI\SPITransport;

/**
 * The chip on a chip select. The first byte of each selection is R/W in D7, MB in D6 and the register in D5:D0; it is
 * kept in $commands. Without MB, only one byte is read or written.
 */
final class FakeADXLOnSPI extends SPITransport implements Transacts
{
    /** @var list<int> */
    public array $commands = [];

    public function __construct(public readonly FakeADXLChip $chip, int $chip_select = 0)
    {
        parent::__construct($chip_select);
    }

    public function transact(Transaction $transaction): TransactionOutcome
    {
        $this->chip->begin();
        $command = null;
        $reads = [];

        foreach ($transaction->segments() as $segment) {
            if ($segment->kind === SegmentKind::RELEASE) {
                $command = null;

                continue;
            }

            if ($segment->kind === SegmentKind::WAIT) {
                $this->chip->log("wait {$segment->microseconds}");

                continue;
            }

            $bytes = $segment->kind === SegmentKind::WRITE ? $segment->bytes : str_repeat("\0", $segment->length);

            if (is_null($command)) {
                $this->commands[] = $command = ord($bytes[0]);
                $bytes = substr($bytes, 1);
            }

            if ($bytes === '') {
                continue;
            }

            $length = $command & 0x40 ? strlen($bytes) : 1;

            if ($command & 0x80) {
                $reads[] = str_pad($this->chip->read($command & 0x3F, $length), strlen($bytes), "\0");
            } else {
                $this->chip->write($command & 0x3F, substr($bytes, 0, $length));
            }
        }

        return TransactionOutcome::completed($reads);
    }

    public function handle(): string
    {
        return 'fake';
    }

    public function read(int $len): array|false
    {
        return false;
    }

    public function write(array|string $data): int
    {
        return -1;
    }

    public function transfer(array|string $data): array|false
    {
        return false;
    }

    public function writeRead(array|string $bytes_to_write, int $bytes_to_read): array|false
    {
        return false;
    }

    public function speed(int $hz): static
    {
        $this->hz = $hz;

        return $this;
    }

    protected function beginSelection(): void {}

    protected function endSelection(): void {}

    protected function release(): void {}
}
