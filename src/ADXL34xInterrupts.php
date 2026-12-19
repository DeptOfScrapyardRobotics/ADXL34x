<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use Closure;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptFunctions;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptMap;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xInterruptLine;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\WakesOnEdges;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\LoopResources\Wakeable;
use Voyager\Contracts\IOPools\Pumpable;

/**
 * Delivers the chip's interrupt functions to handlers, and as mail on a loop.
 *
 * What fires is INT_ENABLE; which pin it fires on is INT_MAP. A pin the transport holds an input for is edge-driven:
 * INT_SOURCE is read once it edges, or while it sits at its active level. A pin it does not hold is polled: INT_SOURCE
 * is read on every check. One check reads ACT_TAP_STATUS and INT_SOURCE in one transaction and dispatches every
 * enabled function they report; DATA_READY, WATERMARK and OVERRUN also read the samples that clear them, so the pin
 * falls again.
 *
 * poll() never waits and wait() blocks. attach() puts the dispatcher on a loop: wired pins that wake the loop wake it,
 * and a timer checks pins that cannot, unwired or sampled ones. All of them share this dispatcher.
 */
final class ADXL34xInterrupts implements Pumpable, Wakeable
{
    /** @var array<int, list<Closure(ADXL34xInterruptEvent): void>> by ADXL34xInterruptFunction value */
    private array $handlers = [];

    /** @var list<ADXL34xInterruptEvent> found on the loop, mailed on its next pump */
    private array $mail = [];

    private ?LoopInterface $loop = null;

    private ?Timer $sampler = null;

    private float $interval_s = 0.01;

    public function __construct(
        private readonly ADXL34x $chip,
        public readonly string $name,
    ) {}

    /** @param  Closure(ADXL34xInterruptEvent): void  $handler */
    public function on(ADXL34xInterruptFunction $function, Closure $handler): static
    {
        $this->handlers[$function->value][] = $handler;

        return $this;
    }

    /** Drops one handler, or every handler for the function when none is given. */
    public function off(ADXL34xInterruptFunction $function, ?Closure $handler = null): static
    {
        $this->handlers[$function->value] = is_null($handler) ? [] : array_values(array_filter(
            $this->handlers[$function->value] ?? [],
            fn (Closure $registered): bool => $registered !== $handler,
        ));

        return $this;
    }

    /** @return list<Closure(ADXL34xInterruptEvent): void> */
    public function handlers(ADXL34xInterruptFunction $function): array
    {
        return $this->handlers[$function->value] ?? [];
    }

    /** Turns functions on in INT_ENABLE, keeping the others as they are. */
    public function enable(ADXL34xInterruptFunction ...$functions): static
    {
        return $this->mask($functions, true);
    }

    public function disable(ADXL34xInterruptFunction ...$functions): static
    {
        return $this->mask($functions, false);
    }

    /** Sends functions to one pin in INT_MAP, keeping the others where they are. */
    public function route(ADXL34xInterruptLine $line, ADXL34xInterruptFunction ...$functions): static
    {
        [, $map] = $this->chip->interruptRouting();

        foreach ($functions as $function) {
            $map = $map->with($function, $line);
        }

        $this->chip->setInterruptMap($map);

        return $this;
    }

    /**
     * Checks once, dispatches what fired, never waits.
     *
     * @return list<ADXL34xInterruptEvent>
     */
    public function poll(): array
    {
        [$enabled, $map] = $this->chip->interruptRouting();
        $lines = $this->routedLines($enabled, $map);

        if ($lines === []) {
            return [];
        }

        $edges = [];
        $due = false;

        foreach ($lines as $number => $input) {
            if (is_null($input)) {
                $due = true;

                continue;
            }

            $seen = $this->edges($input);

            if ($seen !== []) {
                // the newest: an older edge was for something already read and cleared
                $edges[$number] = end($seen)->timestamp;
            }

            $due = $due || $seen !== [] || $this->asserted($input);
        }

        return $due ? $this->dispatch($enabled, $map, $edges) : [];
    }

    /**
     * Blocks until something fires or $timeout_ms passes. With one routed pin, wired, it waits in the pin's listen();
     * otherwise it checks every $poll_interval_us.
     *
     * @return list<ADXL34xInterruptEvent>
     */
    public function wait(int $timeout_ms, int $poll_interval_us = 1_000): array
    {
        $deadline = hrtime(true) + $timeout_ms * 1_000_000;

        while (true) {
            if (($events = $this->poll()) !== []) {
                return $events;
            }

            $remaining_ns = $deadline - hrtime(true);

            if ($remaining_ns <= 0) {
                return [];
            }

            [$enabled, $map] = $this->chip->interruptRouting();
            $lines = $this->routedLines($enabled, $map);

            if (count($lines) === 1 && ! is_null($input = reset($lines))) {
                $active_low = $this->chip->interruptsActiveLow();
                $edge = $input->listen((int) ceil($remaining_ns / 1_000_000), ! $active_low, $active_low);

                if (! is_null($edge) && ($events = $this->dispatch($enabled, $map, [key($lines) => $edge->timestamp])) !== []) {
                    return $events;
                }

                continue;
            }

            usleep((int) min($poll_interval_us, ceil($remaining_ns / 1_000)));
        }
    }

    /**
     * Puts the dispatcher on $loop under its name. Wired pins that wake the loop wake it; while any routed pin cannot,
     * a timer named <name>.sampler checks every $interval_s. Handlers run when a check finds something, and the loop
     * mails each event. A first check runs at once, so a pin that already sits asserted is served.
     */
    public function attach(LoopInterface $loop, float $interval_s = 0.01): static
    {
        $this->detach();
        [$this->loop, $this->interval_s] = [$loop, $interval_s];
        $loop->resource($this->name, $this);
        $this->settle();
        array_push($this->mail, ...$this->poll());

        return $this;
    }

    /** Takes the dispatcher and its timer off the loop. */
    public function detach(): void
    {
        if (is_null($this->loop)) {
            return;
        }

        $this->sampler?->cancel();
        $this->loop->forget("{$this->name}.sampler");
        $this->loop->forget($this->name);
        [$this->loop, $this->sampler] = [null, null];
    }

    /** The chip calls this when INT_ENABLE, INT_MAP or INT_INVERT changes, so the timer follows the routing. */
    public function rerouted(): void
    {
        $this->settle();
    }

    public function wakes(): array
    {
        [$enabled, $map] = $this->chip->interruptRouting();
        $wakes = [];

        foreach ($this->routedLines($enabled, $map) as $input) {
            if ($input instanceof WakesOnEdges) {
                array_push($wakes, ...$input->wakes());
            }
        }

        return $wakes;
    }

    public function woke(array $fired): void
    {
        array_push($this->mail, ...$this->poll());
    }

    public function pump(): array
    {
        [$mail, $this->mail] = [$this->mail, []];

        return $mail;
    }

    /** @param  list<ADXL34xInterruptFunction>  $functions */
    private function mask(array $functions, bool $set): static
    {
        [$enabled] = $this->chip->interruptRouting();

        foreach ($functions as $function) {
            $enabled = $enabled->with($function, $set);
        }

        $this->chip->setEnabledInterrupts($enabled);

        return $this;
    }

    /** On a loop, a timer while any routed pin cannot wake it; none otherwise. */
    private function settle(): void
    {
        if (is_null($this->loop)) {
            return;
        }

        [$enabled, $map] = $this->chip->interruptRouting();
        $sampled = array_any(
            $this->routedLines($enabled, $map),
            fn (?DigitalInTransport $input): bool => ! $input instanceof WakesOnEdges || $input->wakes() === [],
        );

        if ($sampled === ! is_null($this->sampler)) {
            return;
        }

        if (! $sampled) {
            $this->sampler?->cancel();
            $this->loop->forget("{$this->name}.sampler");
            $this->sampler = null;

            return;
        }

        $this->sampler = $this->loop->every($this->interval_s, function (): void {
            array_push($this->mail, ...$this->poll());
        }, "{$this->name}.sampler");
    }

    /**
     * The pins at least one enabled function is routed to, each with its wired input or null.
     *
     * @return array<int, ?DigitalInTransport> by ADXL34xInterruptLine value
     */
    private function routedLines(ADXL34xInterruptFunctions $enabled, ADXL34xInterruptMap $map): array
    {
        $lines = [];

        foreach ($enabled->functions() as $function) {
            $line = $map->lineFor($function);

            if (! array_key_exists($line->value, $lines)) {
                $lines[$line->value] = $this->chip->transport()->interruptPin($line);
            }
        }

        ksort($lines);

        return $lines;
    }

    private function edges(DigitalInTransport $input): array
    {
        $active_low = $this->chip->interruptsActiveLow();

        return $input->pollEdges(! $active_low, $active_low);
    }

    private function asserted(DigitalInTransport $input): bool
    {
        return $input->read() !== $this->chip->interruptsActiveLow();
    }

    /**
     * One ACT_TAP_STATUS and INT_SOURCE read; every enabled function they report becomes an event. While a wired pin
     * is still asserted after it, something fired meanwhile and gave no new edge, so it reads again, at most eight
     * times.
     *
     * @param  array<int, int|float>  $edges  pin → edge time, for pins that edged on this check
     * @return list<ADXL34xInterruptEvent>
     */
    private function dispatch(ADXL34xInterruptFunctions $enabled, ADXL34xInterruptMap $map, array $edges): array
    {
        $events = [];

        for ($pass = 0; $pass < 8; $pass++) {
            [$status, $source] = $this->chip->tapStatusAndSource();
            $now = hrtime(true);
            $fired = array_values(array_filter($source->functions(), fn (ADXL34xInterruptFunction $function): bool => $enabled->has($function)));
            $samples = array_any($fired, $this->carriesSamples(...)) ? $this->chip->drain() : [];

            foreach ($fired as $function) {
                $line = $map->lineFor($function);
                $carries = $this->carriesSamples($function);
                $event = new ADXL34xInterruptEvent($this->name, $function, $line, $edges[$line->value] ?? $now, $status, $carries ? $samples : []);
                $events[] = $event;

                foreach ($this->handlers($function) as $handler) {
                    $handler($event);
                }
            }

            $edges = [];

            if ($fired === [] || ! $this->stillAsserted($enabled, $map)) {
                return $events;
            }
        }

        return $events;
    }

    /** The functions that stay set until the samples are read: the read that clears them is what they deliver. */
    private function carriesSamples(ADXL34xInterruptFunction $function): bool
    {
        return in_array($function, [ADXL34xInterruptFunction::DATA_READY, ADXL34xInterruptFunction::WATERMARK, ADXL34xInterruptFunction::OVERRUN], true);
    }

    private function stillAsserted(ADXL34xInterruptFunctions $enabled, ADXL34xInterruptMap $map): bool
    {
        return array_any(
            $this->routedLines($enabled, $map),
            fn (?DigitalInTransport $input): bool => ! is_null($input) && $this->asserted($input),
        );
    }
}
