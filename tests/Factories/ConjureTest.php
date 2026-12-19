<?php

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL343;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL345;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xException;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Providers\ADXL34xServiceProvider;
use GeneralPurposeIO\Contracts\Digital\LineBias;
use GeneralPurposeIO\Contracts\SPI\SPIMode;

/** The config the provider merges, with the app's wiring over it, and the provider booted onto the bench's catalog. */
function conjureBench(array $circuits): array
{
    $bench = fakeBench(['circuits' => $circuits]);
    $provider = new ADXL34xServiceProvider($bench['app']);
    $provider->register();
    $provider->boot();

    return $bench;
}

it('conjures a booted ADXL343 on I2C with its INT pin, at the range and rate the config gives', function (): void {
    $bench = conjureBench(['adxl343' => ['configs' => ['i2c' => [
        'driver' => 'fake', 'device' => 1, 'range' => 4, 'rate' => 200,
        'int1' => ['enabled' => true, 'driver' => 'fake', 'device' => 'gpio0', 'pin' => 12],
    ]]]]);

    $adxl = $bench['app']->make('circuit')->conjure('adxl343');
    $chip = $bench['i2c']->chips['1:83'];

    expect($adxl)->toBeInstanceOf(ADXL343::class)
        ->and($adxl->hasBooted())->toBeTrue()
        ->and($bench['i2c']->opened)->toBe([1])
        ->and([$chip->registers[0x2C], $chip->registers[0x31]])->toBe([0x0B, 0x09])
        ->and($adxl->transport()->interruptPin(ADXL34xInterruptLine::INT1))->toBe($bench['digital']->inputs['gpio0:12'])
        ->and($bench['digital']->biases['gpio0:12'])->toBe(LineBias::AS_IS)
        ->and($adxl->transport()->interruptPin(ADXL34xInterruptLine::INT2))->toBeNull()
        ->and($adxl->measure()->z)->toEqualWithDelta(0.9984, 1e-9);
});

it('conjures an ADXL345 on SPI in mode 3, its chip select at its own clock, with both INT pins after the bus', function (): void {
    $bench = conjureBench(['adxl345' => ['default_config' => 'spi', 'configs' => ['spi' => [
        'driver' => 'fake', 'device' => 'ftdi', 'chip_select' => 3, 'speed' => 2_000_000,
        'int1' => ['enabled' => true, 'driver' => 'fake', 'device' => 'ftdi', 'pin' => 4],
        'int2' => ['enabled' => true, 'driver' => 'fake', 'device' => 'ftdi', 'pin' => 5],
    ]]]]);

    $adxl = $bench['app']->make('circuit')->conjure('adxl345');

    expect($adxl)->toBeInstanceOf(ADXL345::class)
        ->and($bench['spi']->settingsOf('ftdi')->mode)->toBe(SPIMode::MODE_3)
        ->and($bench['spi']->selects['ftdi:3']->clock())->toBe(2_000_000)
        ->and(array_keys($bench['digital']->inputs))->toBe(['ftdi:4', 'ftdi:5'])
        ->and($bench['spi']->chips['ftdi:3']->registers[0x2D])->toBe(0x08);
});

it('shares a bus the app opened in mode 3, and refuses one in another mode', function (int $mode, ?string $refusal): void {
    $bench = conjureBench(['adxl345' => ['default_config' => 'spi', 'configs' => ['spi' => ['driver' => 'fake', 'device' => 0, 'chip_select' => 1]]]]);
    $bench['app']->make('gpio.spi')->driver('fake')->connectTo(0)->mode(SPIMode::from($mode))->register();
    $conjure = fn () => $bench['app']->make('circuit')->conjure('adxl345');

    $refusal ? expect($conjure)->toThrow(ADXL34xException::class, $refusal) : expect($conjure())->toBeInstanceOf(ADXL345::class);
    expect($bench['spi']->opened)->toBe([0]);
})->with([
    'mode 3' => [3, null],
    'mode 0, as a panel opens it' => [0, 'opened in mode 0'],
]);

it('refuses an SPI clock past 5 MHz, a range or rate the chips do not have', function (array $wiring, string $refusal): void {
    $bench = conjureBench(['adxl345' => ['default_config' => 'spi', 'configs' => ['spi' => ['driver' => 'fake', 'device' => 0, ...$wiring]]]]);

    expect(fn () => $bench['app']->make('circuit')->conjure('adxl345'))->toThrow(ADXL34xException::class, $refusal);
})->with([
    [['speed' => 8_000_000], 'got 8000000 Hz'],
    [['range' => 6], 'got 6'],
    [['rate' => 60], 'no 60 Hz'],
]);

it('leaves a conjured chip unbooted when the config says so', function (): void {
    $bench = conjureBench(['adxl343' => ['configs' => ['i2c' => ['driver' => 'fake', 'device' => 1, 'boot_now' => false]]]]);

    $adxl = $bench['app']->make('circuit')->conjure('adxl343');

    expect($adxl->hasBooted())->toBeFalse()
        ->and($bench['i2c']->chips['1:83']->transactions)->toBe([]);
});
