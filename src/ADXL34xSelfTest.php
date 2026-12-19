<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xAxis;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xStep;

/**
 * What a self-test found: the change each axis showed with the self-test force on, in counts of 3.9 mg, and the
 * limits the data sheets give for it at the supply voltage the test was judged at.
 */
final readonly class ADXL34xSelfTest
{
    /** @var array<string, array{change: float, least: float, most: float}> by ADXL34xAxis value */
    public array $axes;

    /** @param  array<string, float>  $changes  counts by ADXL34xAxis value */
    public function __construct(array $changes, public float $supply_volts)
    {
        $axes = [];

        foreach (ADXL34xAxis::cases() as $axis) {
            $factor = $axis->selfTestFactor($supply_volts);
            [$least, $most] = $axis->selfTestCounts();
            $axes[$axis->value] = ['change' => $changes[$axis->value], 'least' => $least * $factor, 'most' => $most * $factor];
        }

        $this->axes = $axes;
    }

    public function passed(?ADXL34xAxis $axis = null): bool
    {
        if (is_null($axis)) {
            return array_all(ADXL34xAxis::cases(), fn (ADXL34xAxis $each): bool => $this->passed($each));
        }

        ['change' => $change, 'least' => $least, 'most' => $most] = $this->axes[$axis->value];

        return $change >= $least && $change <= $most;
    }

    /** The change on one axis in g. */
    public function changeG(ADXL34xAxis $axis): float
    {
        return $this->axes[$axis->value]['change'] * ADXL34xStep::SAMPLE->size();
    }
}
