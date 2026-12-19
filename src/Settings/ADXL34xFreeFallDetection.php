<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xStep;

/**
 * Free fall: THRESH_FF and TIME_FF (0x28, 0x29). All three axes under the threshold for at least the time. The data
 * sheets recommend 300 mg to 600 mg and 100 ms to 350 ms; values keep to 62.5 mg and 5 ms steps.
 */
final readonly class ADXL34xFreeFallDetection implements ADXL34xSetting
{
    public float $threshold_g;

    public float $time_ms;

    /** @throws ADXL34xException when the threshold is beyond 15.94 g or the time beyond 1275 ms */
    public function __construct(float $threshold_g = 0.0, float $time_ms = 0.0)
    {
        $this->threshold_g = ADXL34xStep::THRESHOLD->value(ADXL34xStep::THRESHOLD->counts($threshold_g, 'free-fall threshold'));
        $this->time_ms = ADXL34xStep::FREE_FALL_TIME->value(ADXL34xStep::FREE_FALL_TIME->counts($time_ms, 'free-fall time'));
    }

    public static function runs(): array
    {
        return [[ADXL34xRegister::THRESH_FF, 2]];
    }

    public static function fromRuns(array $bytes): static
    {
        [$threshold, $time] = array_values(unpack('C2', $bytes[0]));

        return new static(ADXL34xStep::THRESHOLD->value($threshold), ADXL34xStep::FREE_FALL_TIME->value($time));
    }

    public function toRuns(): array
    {
        return [[ADXL34xRegister::THRESH_FF, pack(
            'C2',
            ADXL34xStep::THRESHOLD->counts($this->threshold_g, 'free-fall threshold'),
            ADXL34xStep::FREE_FALL_TIME->counts($this->time_ms, 'free-fall time'),
        )]];
    }
}
