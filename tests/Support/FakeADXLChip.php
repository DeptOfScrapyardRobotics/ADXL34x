<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;

/**
 * The chip's registers as both data sheets give them, behind either fake bus. Reset values as at power-on: DEVID
 * 0xE5, BW_RATE 0x0A, INT_SOURCE 0x02. While measuring, a sample lands every $reads_per_sample reads of INT_SOURCE;
 * each is the next of $samples, or $resting, in full-resolution counts, plus $self_test_shift while SELF_TEST is set,
 * formatted the way DATA_FORMAT says. Reading INT_SOURCE clears the latched functions; reading the data clears
 * DATA_READY and Overrun, and in a FIFO mode pops the oldest entry. The INT pins follow INT_SOURCE, INT_ENABLE,
 * INT_MAP and INT_INVERT after every conversation.
 */
final class FakeADXLChip
{
    /** @var array<int, int> */
    public array $registers = [];

    /** @var list<list<string>> each transaction's conversations: "w 2D 08", "r 32 6", "wait 5" */
    public array $transactions = [];

    /** @var array{int, int, int} 1 g on z, at 3.9 mg a count */
    public array $resting = [0, 0, 256];

    /** @var list<array{int, int, int}> samples to land before $resting */
    public array $samples = [];

    /** @var array{int, int, int} within the data sheets' limits at 3.3 V */
    public array $self_test_shift = [300, -300, 500];

    public int $reads_per_sample = 2;

    /** Whether samples land on their own; off, only land() brings one. */
    public bool $sampling = true;

    public bool $present = true;

    /** @var list<array{int, int, int}> oldest first */
    public array $fifo = [];

    /** @var array<int, ?FakeInterruptPin> by pin number */
    public array $pins = [1 => null, 2 => null];

    private ?int $countdown = null;

    public function __construct()
    {
        $this->registers = array_fill(0, 0x3A, 0);
        $this->registers[0x00] = 0xE5;
        $this->registers[0x2C] = 0x0A;
        $this->registers[0x30] = 0x02;
    }

    /** A transaction starts: its conversations are logged together. */
    public function begin(): void
    {
        $this->transactions[] = [];
    }

    public function log(string $entry): void
    {
        $this->transactions[array_key_last($this->transactions)][] = $entry;
    }

    public function read(int $register, int $length): string
    {
        $this->log(sprintf('r %02X %d', $register, $length));
        $bytes = '';

        for ($i = 0; $i < $length; $i++) {
            $bytes .= chr($this->registers[$register + $i] ?? 0);
        }

        if ($register <= 0x30 && $register + $length > 0x30) {
            $this->tick();
            $this->registers[0x30] &= ~0b01111100;
        }

        if ($register <= 0x37 && $register + $length > 0x32) {
            $this->dataRead();
        }

        if ($register === 0x39) {
            return chr($this->registers[0x39] & 0x80 | count($this->fifo));
        }

        $this->settlePins();

        return $bytes;
    }

    public function write(int $register, string $bytes): void
    {
        $this->log(sprintf('w %02X %s', $register, strtoupper(bin2hex($bytes))));

        foreach (str_split($bytes) as $i => $byte) {
            $this->registers[$register + $i] = ord($byte);
        }

        if ($register <= 0x38 && $register + strlen($bytes) > 0x38 && $this->fifoMode() === 0) {
            $this->fifo = [];
        }

        $this->settlePins();
    }

    /** One sample lands now. */
    public function land(): void
    {
        $counts = array_shift($this->samples) ?? $this->resting;

        if ($this->registers[0x31] & 0x80) {
            $counts = array_map(fn (int $c, int $s): int => $c + $s, $counts, $this->self_test_shift);
        }

        if ($this->fifoMode() === 0) {
            $this->registers[0x30] |= ($this->registers[0x30] & 0x80) ? 0x01 : 0;
            $this->place($counts);
            $this->registers[0x30] |= 0x80;
        } else {
            if (count($this->fifo) === 32) {
                $this->fifoMode() === 0b10 ? array_shift($this->fifo) : $counts = null;
                $this->registers[0x30] |= 0x01;
            }

            if (! is_null($counts)) {
                $this->fifo[] = $counts;
            }

            $this->place($this->fifo[0]);
            $this->registers[0x30] |= 0x80;
            $this->watermark();
        }

        $this->settlePins();
    }

    /** A function fires, with ACT_TAP_STATUS as the chip would set it. */
    public function fire(ADXL34xInterruptFunction $function, int $tap_status = 0): void
    {
        $this->registers[0x30] |= $function->mask();
        $this->registers[0x2B] = $tap_status;
        $this->settlePins();
    }

    public function attach(int $number, FakeInterruptPin $pin): void
    {
        $this->pins[$number] = $pin;
        $this->settlePins();
    }

    private function tick(): void
    {
        $this->countdown ??= $this->reads_per_sample;

        if (! $this->sampling || ($this->registers[0x2D] & 0x08) === 0 || --$this->countdown > 0) {
            return;
        }

        $this->countdown = $this->reads_per_sample;
        $this->land();
    }

    private function dataRead(): void
    {
        $this->registers[0x30] &= ~0x81;

        if ($this->fifoMode() === 0 || $this->fifo === []) {
            return;
        }

        array_shift($this->fifo);

        if ($this->fifo !== []) {
            $this->place($this->fifo[0]);
            $this->registers[0x30] |= 0x80;
        }

        $this->watermark();
    }

    private function watermark(): void
    {
        $this->registers[0x30] = count($this->fifo) >= ($this->registers[0x38] & 0x1F)
            ? $this->registers[0x30] | 0x02
            : $this->registers[0x30] & ~0x02;
    }

    private function fifoMode(): int
    {
        return $this->registers[0x38] >> 6;
    }

    /** @param  array{int, int, int}  $counts  full-resolution counts */
    private function place(array $counts): void
    {
        $format = $this->registers[0x31];
        $range = $format & 0b11;
        $bits = ($format & 0x08) ? 10 + $range : 10;

        foreach (array_values($counts) as $axis => $count) {
            $value = ($format & 0x08) ? $count : $count >> $range;
            $value = ($format & 0x04) ? $value << (16 - $bits) : $value;
            $word = $value & 0xFFFF;
            $this->registers[0x32 + 2 * $axis] = $word & 0xFF;
            $this->registers[0x33 + 2 * $axis] = $word >> 8;
        }
    }

    private function settlePins(): void
    {
        $firing = $this->registers[0x30] & $this->registers[0x2E];
        $map = $this->registers[0x2F];
        $active_low = ($this->registers[0x31] & 0x20) !== 0;

        foreach ($this->pins as $number => $pin) {
            $asserted = ($firing & ($number === 2 ? $map : ~$map)) !== 0;
            $pin?->drive($asserted !== $active_low);
        }
    }
}
