---
type: Guide
title: Interrupts
description: The chip's eight interrupt functions through $adxl->interrupts() — enabling and routing, handlers, poll(), wait(), and the event loop, where wired pins wake it, sampled or unwired pins get a timer, and every event is mailed.
resource: src/ADXL34xInterrupts.php
tags: [interrupts, int1, int2, data-ready, tap, activity, free-fall, event-loop, mail]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T12:00:00Z }
sources:
  - id: interrupts
    resource: src/ADXL34xInterrupts.php
    title: ADXL34xInterrupts
  - id: event
    resource: src/ADXL34xInterruptEvent.php
    title: ADXL34xInterruptEvent
  - id: function
    resource: src/Enums/ADXL34xInterruptFunction.php
    title: ADXL34xInterruptFunction
  - id: transport
    resource: src/Transports/ADXL34xTransport.php
    title: ADXL34xTransport::interruptPin()
---

# Pieces

| Piece | Role |
|---|---|
| `ADXL34xInterruptFunction` | one case per bit: `DATA_READY` 7, `SINGLE_TAP`, `DOUBLE_TAP`, `ACTIVITY`, `INACTIVITY`, `FREE_FALL`, `WATERMARK`, `OVERRUN` 0[^function] |
| `ADXL34xInterruptLine` | `INT1`, `INT2` |
| `ADXL34xInterrupts` | the dispatcher, one per chip: `$adxl->interrupts(?string $name)`, named for the chip's slug unless given a name[^interrupts] |
| `ADXL34xInterruptEvent` | one function that fired: `source`, `function`, `line`, `timestamp_ns`, `status` (ACT_TAP_STATUS), `readings`; a `NamedSignal` mailed as `<source>.<function>`, such as `adxl343.single_tap`[^event] |
| `ADXL34xTransport::interruptPin($line)` | the wired `DigitalInTransport`, or null[^transport] |

# Enabling and routing

INT_ENABLE says what fires; INT_MAP says on which pin. `enable(...$functions)` and `disable(...)` change only the functions named; `route($line, ...$functions)` moves only those. Each is one write. `setInterruptsActiveLow()` sets INT_INVERT; the dispatcher listens for the matching edge.

# Handlers and checks

`on($function, $handler)` adds a handler; `off($function, ?$handler)` drops one, or all for that function.

One check reads ACT_TAP_STATUS and INT_SOURCE in one transaction, so the status that explains a tap or activity is read before INT_SOURCE clears it. Every enabled function INT_SOURCE reports becomes an event and runs its handlers. DATA_READY, WATERMARK and OVERRUN clear only when the samples are read, so the check reads them (`drain()`) and the event carries them, oldest first. While a wired pin is still asserted after a check, something fired meanwhile without a new edge, and it checks again, at most eight times.

INT_SOURCE powers up with WATERMARK set; only enabled functions become events, so that bit never does unless WATERMARK is enabled.

| Call | Waits | Checks |
|---|---|---|
| `poll()` | never | when a wired pin edged or sits asserted, or always when a routed pin is unwired |
| `wait($timeout_ms)` | until something fires or the timeout | with one routed pin, wired: in the pin's `listen()`; otherwise every `$poll_interval_us` (1 ms) |

# On the event loop

`attach($loop, $interval_s = 0.01)` puts the dispatcher on the loop under its name, as a `Wakeable` and `Pumpable` resource. A routed pin whose transport `WakesOnEdges` (a Linux GPIO line) wakes the loop itself and costs nothing while quiet. While any routed pin cannot (an FT232H pin is sampled, an unwired one has no pin), a timer named `<name>.sampler` checks every `$interval_s`. Enabling, disabling or rerouting adds or removes the timer to match (`rerouted()`). A first check runs at once, so a pin already asserted is served.

Every event found on the loop is mailed on the next pump; handlers run too. `detach()` takes the dispatcher and its timer off the loop.

# Live reference

2026-12-15, DATA_READY at 100 Hz for `wait()` and at 25 Hz on the loop.

| | ADXL343, INT1 on a Pi Zero 2 W line | ADXL345, INT1 and INT2 on FT232H C0 and C1 |
|---|---|---|
| `wait()` returns after the edge | 1.5 ms: the two reads that clear the pin | 0.3 to 1.5 ms after the sampled edge |
| On the loop, 2 s at 25 Hz | 51 events, 39.05 ms apart (39.04 to 39.06), no timer | 53 events, median 39.34 ms apart (30.0 to 45.2), the 10 ms sampler |

The first `wait()` in a PHP process without opcache took 7.8 ms longer on the Pi Zero: it compiles the 15 classes the pin's `listen()` and the dispatcher use.

# Related

* [registers](/registers.md) · [measuring](/measuring.md) · [wiring config](/wiring-config.md)

[^interrupts]: ADXL34xInterrupts
[^event]: ADXL34xInterruptEvent
[^function]: ADXL34xInterruptFunction
[^transport]: ADXL34xTransport::interruptPin()
