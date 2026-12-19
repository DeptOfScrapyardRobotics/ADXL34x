<?php

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xBandwidthRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xFifoControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptFunctions;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapAxes;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xAxis;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xDataRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xFifoMode;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRange;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\AxisOrientation;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\CelestialBody;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xOffset;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xTapDetection;

it('boots in a handful of transactions: DEVID, the settings in standby with the stale sample, then the first fresh one', function (): void {
    [$adxl, $chip] = overI2C();

    expect($adxl->hasBooted())->toBeTrue()
        ->and($chip->transactions)->toBe([
            ['r 00 1'],
            ['w 2D 00', 'w 2E 00', 'w 2F 00', 'w 38 00', 'w 2C 0A', 'w 31 08', 'w 2D 08', 'r 32 6'],
            ['r 30 1'],
            ['r 30 1'],
            ['r 30 1'],
            ['r 32 6'],
        ]);
});

it('measures in g, in m/s², and in multiples of another body\'s gravity', function (): void {
    [$adxl] = overI2C(fn ($chip) => $chip->resting = [-128, 64, 256]);

    $reading = $adxl->measure();

    expect($reading->x)->toEqualWithDelta(-0.4992, 1e-9)
        ->and($reading->y)->toEqualWithDelta(0.2496, 1e-9)
        ->and($reading->z)->toEqualWithDelta(0.9984, 1e-9)
        ->and($reading->metersPerSecondSquared()['z'])->toEqualWithDelta(0.9984 * 9.80665, 1e-9)
        ->and($reading->relativeTo(CelestialBody::LUNA)['z'])->toEqualWithDelta(0.9984 * 9.80665 / 1.625, 1e-9);
});

it('reads one six-byte burst per sample, with the format it last wrote', function (): void {
    [$adxl, $chip] = overI2C();
    $before = count($chip->transactions);

    $adxl->measure();

    expect(array_slice($chip->transactions, $before))->toBe([['r 32 6']]);
});

it('keeps the scale with the format in 10-bit mode', function (): void {
    [$adxl, $chip] = overI2C();
    $adxl->setFullResolution(false);
    $adxl->setRange(ADXL34xRange::G8);
    $chip->land();

    expect($adxl->scale())->toEqualWithDelta(0.0156, 1e-9)
        ->and($adxl->measure()->z)->toEqualWithDelta(64 * 0.0156, 1e-9)
        ->and($chip->registers[0x31])->toBe(0x02);
});

it('changes one field of a register and keeps its others', function (): void {
    [$adxl, $chip] = overI2C();
    $adxl->setBandwidthRate(new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_100, low_power: true));
    $adxl->setInterruptsActiveLow(true);
    $before = count($chip->transactions);

    $adxl->setDataRate(ADXL34xDataRate::HZ_25);
    $adxl->setRange(ADXL34xRange::G16);

    expect(array_slice($chip->transactions, $before))->toBe([['w 2C 18'], ['w 31 2B']])
        ->and($adxl->bandwidthRate())->toEqual(new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_25, true));
});

it('writes and reads a setting that spans registers in one transaction', function (): void {
    [$adxl, $chip] = overI2C();
    $before = count($chip->transactions);
    $tap = new ADXL34xTapDetection(3.0, 10.0, 20.0, 300.0, new ADXL34xTapAxes(z: true));

    $adxl->setTapDetection($tap);
    $adxl->setOffset(new ADXL34xOffset(z: -0.0156));

    expect(array_slice($chip->transactions, $before))->toBe([
        ['w 1D 30', 'w 21 1010F0', 'w 2A 01'],
        ['w 1E 0000FF'],
    ])
        ->and($adxl->tapDetection())->toEqual($tap)
        ->and(end($chip->transactions))->toBe(['r 1D 1', 'r 21 3', 'r 2A 1'])
        ->and($adxl->offset()->z)->toEqualWithDelta(-0.0156, 1e-9);
});

it('drains the FIFO oldest first in one transaction', function (): void {
    [$adxl, $chip] = overI2C(function ($chip): void {
        $chip->samples = [[1, 0, 256], [2, 0, 256], [3, 0, 256], [4, 0, 256], [5, 0, 256]];
    });
    $chip->samples = [[1, 0, 256], [2, 0, 256], [3, 0, 256]];
    $adxl->setFifoControl(new ADXL34xFifoControl(ADXL34xFifoMode::STREAM, 16));

    foreach (range(1, 3) as $_) {
        $chip->land();
    }

    $before = count($chip->transactions);
    $readings = $adxl->drain();

    expect(array_map(fn ($reading) => round($reading->x / 0.0039), $readings))->toBe([1.0, 2.0, 3.0])
        ->and(array_slice($chip->transactions, $before))->toBe([['r 39 1'], ['r 32 6', 'r 32 6', 'r 32 6']])
        ->and($chip->fifo)->toBe([]);
});

it('passes a self-test whose change is inside the limits at its supply, and puts every setting back', function (): void {
    [$adxl, $chip] = overI2C();
    $adxl->setEnabledInterrupts(ADXL34xInterruptFunctions::of(ADXL34xInterruptFunction::SINGLE_TAP));
    $adxl->setBandwidthRate(new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_25, low_power: true));

    $test = $adxl->selfTest();

    expect($test->passed())->toBeTrue()
        ->and($test->axes['x']['change'])->toEqualWithDelta(300, 1e-6)
        ->and($test->axes['z']['least'])->toEqualWithDelta(75 * 1.47, 1e-9)
        ->and($test->changeG(ADXL34xAxis::Y))->toEqualWithDelta(-300 * 0.0039, 1e-9)
        ->and([$chip->registers[0x31], $chip->registers[0x2C], $chip->registers[0x2E], $chip->registers[0x38]])->toBe([0x08, 0x18, 0x40, 0x00]);
});

it('fails a self-test on the axis that barely moves', function (): void {
    [$adxl] = overI2C(fn ($chip) => $chip->self_test_shift = [20, -300, 500]);

    $test = $adxl->selfTest(2.5);

    expect($test->passed())->toBeFalse()
        ->and($test->passed(ADXL34xAxis::X))->toBeFalse()
        ->and($test->passed(ADXL34xAxis::Y))->toBeTrue();
});

it('calibrates the offsets so the chip reads 1 g up and none across', function (): void {
    [$adxl, $chip] = overI2C(fn ($chip) => $chip->resting = [12, -20, 240]);

    $offset = $adxl->calibrate(AxisOrientation::Z);

    expect([$chip->registers[0x1E], $chip->registers[0x1F], $chip->registers[0x20]])->toBe([0xFD, 0x05, 0x04])
        ->and($offset->x)->toEqualWithDelta(-3 * 0.0156, 1e-9);
});

it('refuses a chip that is not there, or not an ADXL34x', function (): void {
    expect(fn () => overI2C(fn ($chip) => $chip->present = false))->toThrow(ADXL34xException::class, 'read of DEVID')
        ->and(fn () => overI2C(fn ($chip) => $chip->registers[0] = 0xF2))->toThrow(ADXL34xException::class, 'DEVID reads 0xF2');
});

it('says so when the chip takes no sample', function (): void {
    expect(fn () => overI2C(fn ($chip) => $chip->reads_per_sample = 1_000))->toThrow(ADXL34xException::class, 'no sample within 22.2 ms at 100 Hz');
});

it('sets R/W and MB on the SPI register byte, and leaves the FIFO time to pop between entries', function (): void {
    [$adxl, $chip, $bus] = overSPI();
    $adxl->setFifoControl(new ADXL34xFifoControl(ADXL34xFifoMode::FIFO, 2));
    $chip->land();
    $chip->land();
    $bus->commands = [];
    $before = count($chip->transactions);

    $readings = $adxl->drain();
    $adxl->setOffset(new ADXL34xOffset);

    expect(count($readings))->toBe(2)
        ->and(array_slice($chip->transactions, $before))->toBe([['r 39 1'], ['r 32 6', 'wait 5', 'r 32 6'], ['w 1E 000000']])
        ->and(array_map(dechex(...), $bus->commands))->toBe(['b9', 'f2', 'f2', '5e']);
});

it('boots over SPI the same way', function (): void {
    [$adxl, $chip, $bus] = overSPI();

    expect($adxl->hasBooted())->toBeTrue()
        ->and($chip->transactions[1])->toBe(['w 2D 00', 'w 2E 00', 'w 2F 00', 'w 38 00', 'w 2C 0A', 'w 31 08', 'w 2D 08', 'r 32 6'])
        ->and(array_map(dechex(...), array_slice($bus->commands, 0, 3)))->toBe(['80', '2d', '2e']);
});
