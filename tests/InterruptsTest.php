<?php

use DeptOfScrapyardRobotics\Sensors\ADXL34x\ADXL34xInterruptEvent;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xFifoControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapStatus;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xFifoMode;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Tests\Support\FakeInterruptPin;
use Voyager\IOPools\EventLoop;

/** Whether the loop has something due within 100 ms: a sampler, since its only other timer is the one-second guard. */
function samplerDue(EventLoop $loop): bool
{
    return ($loop->registry->soonestDue() ?? PHP_INT_MAX) - hrtime(true) < 100_000_000;
}

it('reads ACT_TAP_STATUS then INT_SOURCE on an unwired pin, and hands each handler its event', function (): void {
    [$adxl, $chip] = overI2C();
    $seen = [];
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::SINGLE_TAP)
        ->on(ADXL34xInterruptFunction::SINGLE_TAP, function (ADXL34xInterruptEvent $event) use (&$seen): void {
            $seen[] = $event;
        });
    $chip->fire(ADXL34xInterruptFunction::SINGLE_TAP, 0x01);

    $events = $adxl->interrupts()->poll();

    expect($events)->toHaveCount(1)
        ->and($seen)->toBe($events)
        ->and($events[0]->name())->toBe('adxl343.single_tap')
        ->and($events[0]->line)->toBe(ADXL34xInterruptLine::INT1)
        ->and($events[0]->status)->toEqual(new ADXL34xTapStatus(tap_z: true))
        ->and(end($chip->transactions))->toBe(['r 2B 1', 'r 30 1'])
        ->and($adxl->interrupts()->poll())->toBe([]);
});

it('reads nothing from the bus while a wired pin is quiet', function (): void {
    [$adxl, $chip] = overI2C(int1: new FakeInterruptPin(12));
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::DOUBLE_TAP);
    $before = count($chip->transactions);

    expect($adxl->interrupts()->poll())->toBe([])
        ->and(count($chip->transactions))->toBe($before);
});

it('dispatches when a wired pin edges, stamped with the edge, and the pin falls once INT_SOURCE is read', function (): void {
    [$adxl, $chip] = overI2C(int1: $pin = new FakeInterruptPin(12));
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::FREE_FALL);
    $chip->fire(ADXL34xInterruptFunction::FREE_FALL);
    $risen = hrtime(true);

    [$event] = $adxl->interrupts()->poll();

    expect($event->function)->toBe(ADXL34xInterruptFunction::FREE_FALL)
        ->and($event->timestamp_ns)->toBeLessThanOrEqual($risen)
        ->and($pin->read())->toBeFalse();
});

it('serves a pin that sits asserted with no edge to show for it', function (): void {
    [$adxl, $chip] = overI2C(int1: $pin = new FakeInterruptPin(12));
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::ACTIVITY);
    $chip->fire(ADXL34xInterruptFunction::ACTIVITY, 0x40);
    $pin->pollEdges(true, true);

    expect(array_map(fn ($event) => $event->function, $adxl->interrupts()->poll()))->toBe([ADXL34xInterruptFunction::ACTIVITY])
        ->and($pin->read())->toBeFalse();
});

it('follows INT_INVERT: an active-low pin is served on its falling edge', function (): void {
    [$adxl, $chip] = overI2C(int1: $pin = new FakeInterruptPin(12));
    $adxl->setInterruptsActiveLow(true);
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::SINGLE_TAP);
    $pin->pollEdges(true, true);
    $chip->fire(ADXL34xInterruptFunction::SINGLE_TAP);

    expect($pin->read())->toBeFalse()
        ->and($adxl->interrupts()->poll())->toHaveCount(1)
        ->and($pin->read())->toBeTrue();
});

it('carries the sample DATA_READY was for, read to clear it, on the pin INT_MAP gives it', function (): void {
    [$adxl, $chip] = overI2C(int2: $pin = new FakeInterruptPin(16));
    $adxl->interrupts()->route(ADXL34xInterruptLine::INT2, ADXL34xInterruptFunction::DATA_READY)->enable(ADXL34xInterruptFunction::DATA_READY);
    [$chip->sampling, $chip->samples] = [false, [[0, 0, -256]]];
    $chip->land();

    [$event] = $adxl->interrupts()->poll();

    expect($event->line)->toBe(ADXL34xInterruptLine::INT2)
        ->and($event->readings)->toHaveCount(1)
        ->and($event->readings[0]->z)->toEqualWithDelta(-0.9984, 1e-9)
        ->and($pin->read())->toBeFalse();
});

it('drains the FIFO for a watermark and hands over every sample', function (): void {
    [$adxl, $chip] = overI2C(int1: new FakeInterruptPin(12));
    $adxl->setFifoControl(new ADXL34xFifoControl(ADXL34xFifoMode::FIFO, 4));
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::WATERMARK);
    $chip->sampling = false;

    foreach (range(1, 4) as $_) {
        $chip->land();
    }

    [$event] = $adxl->interrupts()->poll();

    expect($event->function)->toBe(ADXL34xInterruptFunction::WATERMARK)
        ->and($event->readings)->toHaveCount(4)
        ->and($chip->fifo)->toBe([]);
});

it('waits for an event, and gives up on time', function (): void {
    [$adxl, $chip] = overI2C();
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::INACTIVITY);
    $started = hrtime(true);

    expect($adxl->interrupts()->wait(20))->toBe([])
        ->and(hrtime(true) - $started)->toBeGreaterThanOrEqual(20_000_000);

    $chip->fire(ADXL34xInterruptFunction::INACTIVITY);

    expect($adxl->interrupts()->wait(20))->toHaveCount(1);
});

it('mails what a wired pin wakes the loop for, with no timer', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$adxl, $chip] = overI2C(int1: new FakeInterruptPin(12));
    $adxl->interrupts('tilt')->enable(ADXL34xInterruptFunction::DOUBLE_TAP)->attach($loop);
    $loop->at(0.02, fn () => $chip->fire(ADXL34xInterruptFunction::DOUBLE_TAP, 0x04));
    $started = hrtime(true);

    $loop->run();

    expect(array_map(fn ($event) => $event->name(), $mail))->toBe(['tilt.double_tap'])
        ->and(hrtime(true) - $started)->toBeLessThan(500_000_000)
        ->and(samplerDue($loop))->toBeFalse();
});

it('samples a pin that cannot wake the loop, and an unwired one, on a timer', function (?FakeInterruptPin $pin): void {
    $mail = [];
    $loop = testLoop($mail);
    [$adxl, $chip] = overI2C(int1: $pin);
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::FREE_FALL)->attach($loop, 0.005);
    $loop->at(0.02, fn () => $chip->fire(ADXL34xInterruptFunction::FREE_FALL));

    $loop->run();

    expect(array_map(fn ($event) => $event->name(), $mail))->toBe(['adxl343.free_fall'])
        ->and(samplerDue($loop))->toBeTrue()
        ->and($loop->registry->wakeables())->toHaveKey('adxl343');

    $adxl->close();

    expect(samplerDue($loop))->toBeFalse()
        ->and($loop->registry->wakeables())->not->toHaveKey('adxl343');
})->with([
    'sampled, as on an FT232H' => fn () => new FakeInterruptPin(4, wakes_the_loop: false),
    'unwired' => fn () => null,
]);

it('drops the timer once every routed pin can wake the loop', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$adxl] = overI2C(int1: new FakeInterruptPin(12));
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::SINGLE_TAP)->route(ADXL34xInterruptLine::INT2, ADXL34xInterruptFunction::SINGLE_TAP)->attach($loop);

    expect(samplerDue($loop))->toBeTrue();

    $adxl->interrupts()->route(ADXL34xInterruptLine::INT1, ADXL34xInterruptFunction::SINGLE_TAP);

    expect(samplerDue($loop))->toBeFalse();
});

it('drops a handler, and carries an event across as data', function (): void {
    [$adxl, $chip] = overI2C();
    $count = 0;
    $handler = function () use (&$count): void {
        $count++;
    };
    $adxl->interrupts()->enable(ADXL34xInterruptFunction::OVERRUN)->on(ADXL34xInterruptFunction::OVERRUN, $handler)->off(ADXL34xInterruptFunction::OVERRUN, $handler);
    $chip->land();
    $chip->land();

    [$event] = $adxl->interrupts()->poll();

    expect($count)->toBe(0)
        ->and(ADXL34xInterruptEvent::fromData($event->toData()))->toEqual($event)
        ->and($event->uuid())->toStartWith('adxl343.overrun.');
});
