<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support;

use GeneralPurposeIO\SPI\SPIConnectionDriver;
use GeneralPurposeIO\SPI\SPIConnectionFactory;

/** Hands out the chip on each chip select, keyed device:chip select, and keeps each bus transport. */
final class FakeSPIConnectionDriver extends SPIConnectionDriver
{
    /** @var list<string|int> every bus connectTo() opened */
    public array $opened = [];

    /** @var array<string, FakeADXLChip> */
    public array $chips = [];

    /** @var array<string, FakeADXLOnSPI> */
    public array $selects = [];

    protected function newConnection(int|string $device): SPIConnectionFactory
    {
        $this->opened[] = $device;

        return new FakeSPIConnectionFactory($device, $this);
    }

    protected function getTransport(int|string $device, int $chip_select): FakeADXLOnSPI
    {
        $key = "{$device}:{$chip_select}";

        return $this->selects[$key] = new FakeADXLOnSPI($this->chips[$key] ??= new FakeADXLChip, $chip_select);
    }

    protected function closeConnection(mixed $handle): void {}
}
