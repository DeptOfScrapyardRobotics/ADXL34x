---
type: Runbook
title: Hardware smoke
description: Proving a change on the two benches — the Pi Zero 2 W's ADXL343 over I2C through a sketch in a bench app, and the FT232H's ADXL345 over SPI through a scratch script.
tags: [hardware, smoke, raspberry-pi, ft232h, i2c, spi]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T12:00:00Z }
sources:
  - id: base
    resource: src/ADXL34x.php
    title: ADXL34x
  - id: interrupts
    resource: src/ADXL34xInterrupts.php
    title: ADXL34xInterrupts
---

# Rule

The Pest suite stays hardware-free. The chips are proven by a sketch or a script outside this repo, never committed here.

# Benches

| Bench | Chip | Bus | INT |
|---|---|---|---|
| Raspberry Pi Zero 2 W (`pi0`), driver `native` | ADXL343 | I2C bus 1, `0x53` | INT1 → GPIO12; INT2 not wired |
| Mac + FT232H, driver `ftdi` | ADXL345 | SPI mode 3, 5 MHz, chip select 3 (D7) | INT1 → C0 (pin 4), INT2 → C1 (pin 5) |

The Pi Zero also carries a hat whose joystick uses GPIO26; keep the INT wire off the hat's pins. The FT232H also carries a GC9A01 on chip select 0 (D4), DC on D5 and RST on D6; neither chip is selected while the other talks.

# Pi Zero: a sketch in a bench app

A Venusian app with `ScrapyardIOServiceProvider`, `ScrapyardLinuxServiceProvider` and `ADXL34xServiceProvider`, and `config/circuits/adxl343.php` naming `native`, device 1, slave `0x53`, `int1` enabled on `native`, device 0 (gpiochip0), pin 12. Run it with `RUNNER=rocket`. The sketch:

1. `app('circuit')->conjure('adxl343')`, timed; DEVID, POWER_CTL, BW_RATE, DATA_FORMAT, INT_SOURCE.
2. Five `measure()` calls, timed.
3. STREAM with a watermark of 16, 400 ms, then `drain()`, timed; back to BYPASS.
4. `selfTest()`: each axis's change against its limits.
5. DATA_READY routed to each line in turn, `wait(200)` several times: the time from the edge to the return.
6. 25 Hz, DATA_READY on INT1, `attach(app('event-loop'))`; count the mail for 2 s and the gaps between edges.

A `calibrate()` sketch reads the mean of 32 samples, calibrates, reads it again and puts the offsets back.

# FT232H: a script

ext-ftdi 0.12 loaded in the PHP in use; `scrapyard-ftdi` and this package installed in a workbench. The script builds what `spi()` builds, in the same order: `connectTo('ft232h')->mode(SPIMode::MODE_3)->speed(5_000_000)->register()`, `device('ft232h', 3)`, then `input('ft232h', 4)` and `input('ft232h', 5)`, and the chip on an `ADXL34xSPITransport` over them. Then the steps above, with its own `EventLoop` and a `MailHandler` that keeps the mail. `disconnect('ft232h')` in a `finally`.

The engine drives only D0, D1 and D3 until a pin is claimed, so the INT outputs on C0 and C1 are never driven against. Do not run `scrapyard-ftdi`'s `SPI/LoopbackTest` on this bench: it drives C0 and C1.

Expected numbers: [measuring live reference](/measuring.md#live-reference), [interrupts live reference](/interrupts.md#live-reference).

# Related

* [measuring](/measuring.md) · [interrupts](/interrupts.md)
