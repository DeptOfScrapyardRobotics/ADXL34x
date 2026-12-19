---
type: Guide
title: Measuring
description: measure(), awaitSample(), the FIFO and drain(), units, self-test against the data sheets' limits, calibration, and live timings from both benches.
resource: src/ADXL34x.php
tags: [measuring, reading, fifo, self-test, calibration, units]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T12:00:00Z }
sources:
  - id: base
    resource: src/ADXL34x.php
    title: ADXL34x
  - id: reading
    resource: src/ADXL34xReading.php
    title: ADXL34xReading
  - id: selftest
    resource: src/ADXL34xSelfTest.php
    title: ADXL34xSelfTest
  - id: axis
    resource: src/Enums/ADXL34xAxis.php
    title: ADXL34xAxis
  - id: transport
    resource: src/Transports/ADXL34xTransport.php
    title: ADXL34xTransport
---

# Readings

| Call | What it does | Transactions |
|---|---|---|
| `measure()` | the newest sample | one six-byte read of DATAX0 to DATAZ1 |
| `awaitSample($budget_us)` | the next sample taken after the call: polls INT_SOURCE every 0.5 ms for DATA_READY, then `measure()`; `noSample` after two periods and the turn-on time | one per poll, then one |
| `drain()` | everything in the FIFO, oldest first; in bypass, `[measure()]` | FIFO_STATUS, then one for every entry |

An `ADXL34xReading` is `x`, `y`, `z` in g.[^reading] `magnitude()` is 1 at rest. `metersPerSecondSquared()` multiplies by standard gravity, 9.80665 m/s², which is what the chip's g is wherever it sits. `relativeTo(CelestialBody)` gives multiples of that body's surface gravity. `mean()` averages readings axis by axis.

The scale is DATA_FORMAT's: 3.9 mg per count at full resolution at every range, or 3.9, 7.8, 15.6, 31.2 mg at ±2, 4, 8, 16 g in 10-bit mode. `scale()` returns it.

`awaitSample()` reads INT_SOURCE, which also clears the latched tap, activity and free-fall bits. With a dispatcher on the same chip, wait through `interrupts()` instead.

# The FIFO

`setFifoControl(new ADXL34xFifoControl(ADXL34xFifoMode::STREAM, 16))` keeps the newest 32 samples, with WATERMARK at `samples`; FIFO mode stops once 32 are in; TRIGGER streams until an event on its `trigger` line, then keeps `samples` from before it and fills up. Setting BYPASS empties it.

`drain()` reads FIFO_STATUS, then every entry in one transaction: a six-byte burst per entry, the bus released between them, which pops the FIFO, with the 5 µs the data sheets ask for after each pop.[^transport] The framework cuts the transaction where a bus has a limit, such as Linux's 42 I2C messages per call.

# Self-test

`selfTest(?float $supply_volts, int $samples = 32)` sets 100 Hz, normal power, ±16 g at full resolution, interrupts off and the FIFO bypassed. It averages `$samples` samples with the self-test force off and again with it on, four settling samples before each, then puts every setting back. The FIFO's contents are lost.[^base]

The change per axis is judged against Table 15 of both data sheets, at 2.5 V: X 50 to 540 counts, Y −540 to −50, Z 75 to 875. It scales with the supply by Table 14, interpolated: at 3.3 V by 1.77 on X and Y and 1.47 on Z.[^axis] A supply outside 2.0 to 3.6 V is refused before the chip is touched. `passed()` is every axis; `passed($axis)` and `changeG($axis)` are one.[^selftest]

# Calibration

`calibrate(AxisOrientation $vertical = Z, int $samples = 32)` averages `$samples` settled samples and adds to the offsets what brings that axis to 1 g (−1 g for an `_INVERTED` orientation) and the others to 0. The offset step is 15.6 mg, so the result is within 7.8 mg. Hold the chip still.

# Live reference

2026-12-15. ADXL343 on the Pi Zero 2 W's I2C bus 1 (`native`); ADXL345 on the FT232H's SPI bus at 5 MHz, mode 3 (`ftdi`). Both at 3.3 V, 100 Hz, ±2 g, full resolution.

| | ADXL343, I2C | ADXL345, SPI |
|---|---|---|
| Boot | 50.5 ms (conjured) | 18.2 ms |
| `measure()` | 0.4 ms | 0.2 to 0.6 ms |
| `drain()`, 32 entries | 11.9 ms | 11.4 ms |
| `selfTest()` | 736 ms; X +283, Y −297, Z +690 counts | 753 ms; X +282, Y −291, Z +607 |
| At rest | 0.90 g; 0.993 g after `calibrate()` | 0.92 g |

Both read low at rest by the chips' own Z offsets: the ADXL345 data sheet allows −250 to +250 mg at 0 g on Z and 232 to 286 counts per g. `calibrate()` takes it out.

# Related

* [registers](/registers.md) · [interrupts](/interrupts.md)

[^base]: ADXL34x
[^reading]: ADXL34xReading
[^selftest]: ADXL34xSelfTest
[^axis]: ADXL34xAxis
[^transport]: ADXL34xTransport
