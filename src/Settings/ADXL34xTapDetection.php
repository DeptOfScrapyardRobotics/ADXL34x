<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapAxes;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xStep;

/**
 * Tap and double tap: THRESH_TAP (0x1D), DUR, Latent and Window (0x21 to 0x23) and TAP_AXES (0x2A). A tap is a
 * reading over the threshold for no longer than the duration. A second tap that starts after the latency and within
 * the window is a double tap; a latency or window of 0 turns double tap off. Each value is kept at its register's
 * nearest step: 62.5 mg, 0.625 ms, 1.25 ms and 1.25 ms.
 */
final readonly class ADXL34xTapDetection implements ADXL34xSetting
{
    public float $threshold_g;

    public float $duration_ms;

    public float $latency_ms;

    public float $window_ms;

    /** @throws ADXL34xException when a value is beyond its register: 15.94 g, 159.4 ms, 318.8 ms, 318.8 ms */
    public function __construct(
        float $threshold_g = 0.0,
        float $duration_ms = 0.0,
        float $latency_ms = 0.0,
        float $window_ms = 0.0,
        public ADXL34xTapAxes $axes = new ADXL34xTapAxes,
    ) {
        $this->threshold_g = self::snap(ADXL34xStep::THRESHOLD, $threshold_g, 'tap threshold');
        $this->duration_ms = self::snap(ADXL34xStep::TAP_DURATION, $duration_ms, 'tap duration');
        $this->latency_ms = self::snap(ADXL34xStep::TAP_GAP, $latency_ms, 'tap latency');
        $this->window_ms = self::snap(ADXL34xStep::TAP_GAP, $window_ms, 'tap window');
    }

    public static function runs(): array
    {
        return [[ADXL34xRegister::THRESH_TAP, 1], [ADXL34xRegister::DUR, 3], [ADXL34xRegister::TAP_AXES, 1]];
    }

    public static function fromRuns(array $bytes): static
    {
        [$duration, $latency, $window] = array_values(unpack('C3', $bytes[1]));

        return new static(
            ADXL34xStep::THRESHOLD->value(ord($bytes[0])),
            ADXL34xStep::TAP_DURATION->value($duration),
            ADXL34xStep::TAP_GAP->value($latency),
            ADXL34xStep::TAP_GAP->value($window),
            ADXL34xTapAxes::fromByte(ord($bytes[2])),
        );
    }

    public function toRuns(): array
    {
        return [
            [ADXL34xRegister::THRESH_TAP, chr(ADXL34xStep::THRESHOLD->counts($this->threshold_g, 'tap threshold'))],
            [ADXL34xRegister::DUR, pack(
                'C3',
                ADXL34xStep::TAP_DURATION->counts($this->duration_ms, 'tap duration'),
                ADXL34xStep::TAP_GAP->counts($this->latency_ms, 'tap latency'),
                ADXL34xStep::TAP_GAP->counts($this->window_ms, 'tap window'),
            )],
            [ADXL34xRegister::TAP_AXES, chr($this->axes->toByte())],
        ];
    }

    /** Whether a second tap can count: a latency and a window. */
    public function doubleTaps(): bool
    {
        return $this->latency_ms > 0 && $this->window_ms > 0;
    }

    private static function snap(ADXL34xStep $step, float $value, string $field): float
    {
        return $step->value($step->counts($value, $field));
    }
}
