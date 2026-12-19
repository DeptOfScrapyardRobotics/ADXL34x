<?php

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xActivityControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xBandwidthRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xDataFormat;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xFifoControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xFifoStatus;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptFunctions;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptMap;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xPowerControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapAxes;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapStatus;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xAxis;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xCoupling;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xDataRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xFifoMode;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRange;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xWakeup;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xActivityDetection;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xFreeFallDetection;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xOffset;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xTapDetection;

it('gives back every byte it reads, with the reserved bits as the data sheets write them, and starts at power-on', function (string $breakout, int $reserved, int $reset = 0): void {
    foreach (range(0, 255) as $byte) {
        if (($byte & $reserved) === 0) {
            expect($breakout::fromByte($byte)->toByte())->toBe($byte);
        }
    }

    expect($breakout::none()->toByte())->toBe($reset);
})->with([
    'POWER_CTL' => [ADXL34xPowerControl::class, 0b11000000],
    'BW_RATE' => [ADXL34xBandwidthRate::class, 0b11100000, 0x0A],
    'DATA_FORMAT' => [ADXL34xDataFormat::class, 0b00010000],
    'INT_ENABLE and INT_SOURCE' => [ADXL34xInterruptFunctions::class, 0],
    'INT_MAP' => [ADXL34xInterruptMap::class, 0],
    'TAP_AXES' => [ADXL34xTapAxes::class, 0b11110000],
    'ACT_INACT_CTL' => [ADXL34xActivityControl::class, 0],
    'ACT_TAP_STATUS' => [ADXL34xTapStatus::class, 0b10000000],
    'FIFO_CTL' => [ADXL34xFifoControl::class, 0],
    'FIFO_STATUS' => [ADXL34xFifoStatus::class, 0b01000000],
]);

it('puts Link in D5 and AUTO_SLEEP in D4 of POWER_CTL, as both data sheets do', function (): void {
    expect((new ADXL34xPowerControl(link: true))->toByte())->toBe(0x20)
        ->and((new ADXL34xPowerControl(auto_sleep: true))->toByte())->toBe(0x10)
        ->and(ADXL34xPowerControl::measuring()->toByte())->toBe(0x08)
        ->and(ADXL34xPowerControl::fromByte(0x37))->toEqual(new ADXL34xPowerControl(true, true, false, true, ADXL34xWakeup::HZ_1));
});

it('keeps LOW_POWER apart from the rate in BW_RATE', function (): void {
    expect(ADXL34xBandwidthRate::fromByte(0x0A))->toEqual(new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_100))
        ->and((new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_25, low_power: true))->toByte())->toBe(0x18);
});

it('names each output data rate by its frequency', function (ADXL34xDataRate $rate, float $hz, bool $saves, bool $tests): void {
    expect($rate->hz())->toBe($hz)
        ->and($rate->lowPowerSaves())->toBe($saves)
        ->and($rate->selfTests())->toBe($tests)
        ->and(ADXL34xDataRate::fromHz(round($hz, 2)))->toBe($rate);
})->with([
    [ADXL34xDataRate::HZ_3200, 3200.0, false, true],
    [ADXL34xDataRate::HZ_1600, 1600.0, false, false],
    [ADXL34xDataRate::HZ_400, 400.0, true, true],
    [ADXL34xDataRate::HZ_100, 100.0, true, true],
    [ADXL34xDataRate::HZ_12_5, 12.5, true, false],
    [ADXL34xDataRate::HZ_3_13, 3.125, false, false],
    [ADXL34xDataRate::HZ_0_10, 0.09765625, false, false],
]);

it('refuses a rate or range the chips do not have', function (): void {
    expect(fn () => ADXL34xDataRate::fromHz(120))->toThrow(ADXL34xException::class, 'no 120 Hz')
        ->and(fn () => ADXL34xRange::fromG(3))->toThrow(ADXL34xException::class, 'got 3');
});

it('scales samples by the format: 3.9 mg at full resolution, doubling with the range in 10-bit mode', function (ADXL34xDataFormat $format, float $scale, int $bits): void {
    expect($format->scale())->toEqualWithDelta($scale, 1e-9)
        ->and($format->bits())->toBe($bits);
})->with([
    [new ADXL34xDataFormat(ADXL34xRange::G16, full_resolution: true), 0.0039, 13],
    [new ADXL34xDataFormat(ADXL34xRange::G2, full_resolution: true), 0.0039, 10],
    [new ADXL34xDataFormat(ADXL34xRange::G2), 0.0039, 10],
    [new ADXL34xDataFormat(ADXL34xRange::G8), 0.0156, 10],
    [new ADXL34xDataFormat(ADXL34xRange::G16), 0.0312, 10],
]);

it('reads a sample right- or left-justified', function (): void {
    $right = new ADXL34xDataFormat(ADXL34xRange::G16, full_resolution: true);
    $left = new ADXL34xDataFormat(ADXL34xRange::G16, full_resolution: true, left_justified: true);

    expect($right->counts(0x00, 0x01))->toBe(256)
        ->and($right->counts(0x00, 0xFF))->toBe(-256)
        ->and($left->counts(0x00, 0x08))->toBe(256)
        ->and($left->counts(0x00, 0xF8))->toBe(-256);
});

it('routes each function to its pin by name, and names the functions a byte reports', function (): void {
    $map = ADXL34xInterruptMap::onInt2(ADXL34xInterruptFunction::DATA_READY, ADXL34xInterruptFunction::FREE_FALL);

    expect($map->toByte())->toBe(0x84)
        ->and($map->lineFor(ADXL34xInterruptFunction::SINGLE_TAP))->toBe(ADXL34xInterruptLine::INT1)
        ->and($map->with(ADXL34xInterruptFunction::DATA_READY, ADXL34xInterruptLine::INT1)->toByte())->toBe(0x04)
        ->and(ADXL34xInterruptFunctions::fromByte(0x62)->functions())->toBe([ADXL34xInterruptFunction::SINGLE_TAP, ADXL34xInterruptFunction::DOUBLE_TAP, ADXL34xInterruptFunction::WATERMARK])
        ->and(ADXL34xInterruptFunctions::of(ADXL34xInterruptFunction::OVERRUN)->toByte())->toBe(0x01);
});

it('takes the FIFO mode, trigger pin and sample count from FIFO_CTL', function (): void {
    expect((new ADXL34xFifoControl(ADXL34xFifoMode::STREAM, 16, ADXL34xInterruptLine::INT2))->toByte())->toBe(0xB0)
        ->and(ADXL34xFifoStatus::fromByte(0xA1))->toEqual(new ADXL34xFifoStatus(33, true))
        ->and(fn () => new ADXL34xFifoControl(samples: 32))->toThrow(ADXL34xException::class, 'fifo samples');
});

it('writes a setting across registers as runs, and reads it back the same', function (object $setting, array $runs): void {
    $written = array_map(fn (array $run): array => [$run[0], bin2hex($run[1])], $setting->toRuns());

    expect($written)->toBe($runs)
        ->and($setting::fromRuns(array_map(fn (array $run): string => $run[1], $setting->toRuns())))->toEqual($setting);
})->with([
    'offset' => [new ADXL34xOffset(0.0156, -0.0312, 1.9812), [[ADXL34xRegister::OFSX, '01fe7f']]],
    'tap' => [
        new ADXL34xTapDetection(3.0, 10.0, 20.0, 300.0, new ADXL34xTapAxes(z: true, suppress: true)),
        [[ADXL34xRegister::THRESH_TAP, '30'], [ADXL34xRegister::DUR, '1010f0'], [ADXL34xRegister::TAP_AXES, '09']],
    ],
    'activity' => [
        new ADXL34xActivityDetection(0.5, 0.25, 5, ADXL34xActivityControl::allAxes()),
        [[ADXL34xRegister::THRESH_ACT, '080405ff']],
    ],
    'free fall' => [new ADXL34xFreeFallDetection(0.4375, 100.0), [[ADXL34xRegister::THRESH_FF, '0714']]],
]);

it('keeps a setting at its register\'s nearest step, and refuses one beyond it', function (): void {
    $tap = new ADXL34xTapDetection(threshold_g: 3.03, duration_ms: 10.2);

    expect($tap->threshold_g)->toBe(3.0)
        ->and($tap->duration_ms)->toBe(10.0)
        ->and($tap->doubleTaps())->toBeFalse()
        ->and(fn () => new ADXL34xOffset(z: 2.5))->toThrow(ADXL34xException::class, 'z offset')
        ->and(fn () => new ADXL34xFreeFallDetection(time_ms: 1300))->toThrow(ADXL34xException::class, 'free-fall time')
        ->and(fn () => new ADXL34xActivityDetection(inactivity_seconds: 256))->toThrow(ADXL34xException::class, 'inactivity time')
        ->and((new ADXL34xOffset(1.9))->plus(0.5, 0, 0)->x)->toEqualWithDelta(1.9812, 1e-9);
});

it('scales the self-test limits with the supply as Table 14 does', function (): void {
    expect(ADXL34xAxis::X->selfTestFactor(2.5))->toBe(1.0)
        ->and(ADXL34xAxis::Y->selfTestFactor(3.3))->toEqualWithDelta(1.77, 1e-9)
        ->and(ADXL34xAxis::Z->selfTestFactor(3.3))->toEqualWithDelta(1.47, 1e-9)
        ->and(ADXL34xAxis::Z->selfTestFactor(2.0))->toEqualWithDelta(0.8, 1e-9)
        ->and(ADXL34xAxis::X->selfTestFactor(3.0))->toEqualWithDelta(1.0 + 0.77 * 0.5 / 0.8, 1e-9)
        ->and(fn () => ADXL34xAxis::X->selfTestFactor(5.0))->toThrow(ADXL34xException::class, '5 V');
});

it('reads ACT_TAP_STATUS axes and the AC or DC coupling by name', function (): void {
    expect(ADXL34xTapStatus::fromByte(0x49))->toEqual(new ADXL34xTapStatus(activity_x: true, asleep: true, tap_z: true))
        ->and(ADXL34xActivityControl::fromByte(0x88)->activity_coupling)->toBe(ADXL34xCoupling::AC)
        ->and(ADXL34xActivityControl::fromByte(0x88)->inactivity_coupling)->toBe(ADXL34xCoupling::AC);
});
