<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;

/** One axis, and what the data sheets say about its self-test. */
enum ADXL34xAxis: string
{
    case X = 'x';
    case Y = 'y';
    case Z = 'z';

    /**
     * The self-test change in counts at full resolution, with VS at 2.5 V: Table 15 in both data sheets. Y moves the
     * other way.
     *
     * @return array{int, int} least and most
     */
    public function selfTestCounts(): array
    {
        return match ($this) {
            self::X => [50, 540],
            self::Y => [-540, -50],
            self::Z => [75, 875],
        };
    }

    /**
     * How much the self-test change scales at a supply other than 2.5 V, interpolated between the points of Table 14
     * in both data sheets. The force grows with VS squared.
     *
     * @throws ADXL34xException outside the chips' 2.0 V to 3.6 V
     */
    public function selfTestFactor(float $supply_volts): float
    {
        $points = $this === self::Z
            ? [[2.0, 0.8], [2.5, 1.0], [3.3, 1.47], [3.6, 1.69]]
            : [[2.0, 0.64], [2.5, 1.0], [3.3, 1.77], [3.6, 2.11]];

        if ($supply_volts < 2.0 || $supply_volts > 3.6) {
            throw ADXL34xException::supplyOutOfRange($supply_volts);
        }

        for ($i = 1; $supply_volts > $points[$i][0]; $i++);

        [[$v0, $f0], [$v1, $f1]] = [$points[$i - 1], $points[$i]];

        return $f0 + ($f1 - $f0) * ($supply_volts - $v0) / ($v1 - $v0);
    }
}
