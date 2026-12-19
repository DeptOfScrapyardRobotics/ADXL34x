<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;

/**
 * A setting that spans registers, read and written as one value in one transaction. Each run is a register and the
 * bytes from it on: the chips step to the next register within one read or write.
 */
interface ADXL34xSetting
{
    /** @return list<array{ADXL34xRegister, int}> where it is read from: each run's first register and length */
    public static function runs(): array;

    /** @param  list<string>  $bytes  one string per run, in runs() order */
    public static function fromRuns(array $bytes): static;

    /** @return list<array{ADXL34xRegister, string}> each run's first register and the bytes written there */
    public function toRuns(): array;
}
