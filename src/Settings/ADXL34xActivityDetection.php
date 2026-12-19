<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xActivityControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xStep;

/**
 * Activity and inactivity: THRESH_ACT, THRESH_INACT, TIME_INACT and ACT_INACT_CTL (0x24 to 0x27). Activity is any
 * enabled axis over its threshold; inactivity is every enabled axis under its threshold for the inactivity time.
 * Thresholds keep to 62.5 mg steps, the time to whole seconds.
 */
final readonly class ADXL34xActivityDetection implements ADXL34xSetting
{
    public float $activity_threshold_g;

    public float $inactivity_threshold_g;

    public int $inactivity_seconds;

    /** @throws ADXL34xException when a threshold is beyond 15.94 g or the time beyond 255 s */
    public function __construct(
        float $activity_threshold_g = 0.0,
        float $inactivity_threshold_g = 0.0,
        int $inactivity_seconds = 0,
        public ADXL34xActivityControl $control = new ADXL34xActivityControl,
    ) {
        $this->activity_threshold_g = ADXL34xStep::THRESHOLD->value(ADXL34xStep::THRESHOLD->counts($activity_threshold_g, 'activity threshold'));
        $this->inactivity_threshold_g = ADXL34xStep::THRESHOLD->value(ADXL34xStep::THRESHOLD->counts($inactivity_threshold_g, 'inactivity threshold'));
        $this->inactivity_seconds = ADXL34xStep::INACTIVITY_TIME->counts($inactivity_seconds, 'inactivity time');
    }

    public static function runs(): array
    {
        return [[ADXL34xRegister::THRESH_ACT, 4]];
    }

    public static function fromRuns(array $bytes): static
    {
        [$activity, $inactivity, $seconds, $control] = array_values(unpack('C4', $bytes[0]));

        return new static(
            ADXL34xStep::THRESHOLD->value($activity),
            ADXL34xStep::THRESHOLD->value($inactivity),
            $seconds,
            ADXL34xActivityControl::fromByte($control),
        );
    }

    public function toRuns(): array
    {
        return [[ADXL34xRegister::THRESH_ACT, pack(
            'C4',
            ADXL34xStep::THRESHOLD->counts($this->activity_threshold_g, 'activity threshold'),
            ADXL34xStep::THRESHOLD->counts($this->inactivity_threshold_g, 'inactivity threshold'),
            $this->inactivity_seconds,
            $this->control->toByte(),
        )]];
    }
}
