---
type: Module
title: Package
description: ADXL343 and ADXL345 accelerometer driver for scrapyard-io/framework 0.12 — identity, requires, classes, the two chips, boot, errors.
resource: src/
tags: [overview, sensor, accelerometer, i2c, spi, adxl343, adxl345]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-19T17:30:00Z }
sources:
  - id: base
    resource: src/ADXL34x.php
    title: ADXL34x
  - id: chip
    resource: src/Enums/ADXL34xChip.php
    title: ADXL34xChip
  - id: transport
    resource: src/Transports/ADXL34xTransport.php
    title: ADXL34xTransport
  - id: exception
    resource: src/ADXL34xException.php
    title: ADXL34xException
---

# Identity

`dept-of-scrapyard-robotics/adxl34x` 0.12.0, namespace `DeptOfScrapyardRobotics\Sensors\ADXL34x\`. Requires `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts` ^0.12.0 and `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel` ^0.12.0. `gpio/digital`, `gpio/i2c`, `gpio/spi`, `venusian-voyager/io-pools` and the adapters are `suggest`.

# Classes

| Class | Role |
|---|---|
| `ADXL34x` | abstract `Bootable` + `Sensor`: boot, readings, self-test, calibration, a getter and setter per register or setting, `interrupts()`[^base] |
| `ADXL343`, `ADXL345` | name their `ADXL34xChip` |
| `ADXL34xChip` | catalog slug, class, device id[^chip] |
| `ADXL34xTransport` | registers as checked transactions, `batch()`, `drain()`, the INT pins; `ADXL34xI2CTransport` and `ADXL34xSPITransport` say how a register is addressed[^transport] |
| `ADXL34xReading` | `x`, `y`, `z` in g; `magnitude()`, `metersPerSecondSquared()`, `mean()` |
| `ADXL34xSelfTest` | the change per axis in counts, judged against the data sheets' limits |
| `ADXL34xInterrupts` | handlers, `poll()`, `wait()`, a place on the event loop |
| `ADXL34xInterruptEvent` | one function that fired, mailed as `<source>.<function>` |
| `Breakouts\*` | one per register: [registers](/registers.md) |
| `Settings\*` | one per setting that spans registers: [registers](/registers.md) |

# The two chips

The ADXL343 and ADXL345 have the same register map, reset values, device id (`0xE5`), self-test limits and SPI protocol, so one driver serves both and the subclasses only name their chip.

| | ADXL343 | ADXL345 |
|---|---|---|
| Catalog slug | `adxl343` | `adxl345` |
| I2C address | `0x53` (ALT ADDRESS low), `0x1D` (high) | the same |
| SPI | mode 3, at most 5 MHz | the same |

# Boot

`_boot()` reads DEVID and refuses another chip. Then, in one transaction: standby, interrupts off, every function on INT1, FIFO bypassed, BW_RATE and DATA_FORMAT as configured, measuring, and one read of the data registers to clear a DATA_READY left from before. It returns on the first fresh sample.[^base]

The driver is the chip's only writer, so it keeps what it last wrote to DATA_FORMAT, BW_RATE, INT_ENABLE, INT_MAP and FIFO_CTL. `measure()` is then a single six-byte read.

# Errors

`ADXL34xException` (→ `CircuitException`)[^exception]: `invalidChipId`, `refused` (a transaction the chip did not acknowledge), `busCannotSend`, `noSample`, `settingOutOfRange`, `noSuchRate`, `noSuchRange`, `supplyOutOfRange`, `notConnected`, `spiClockOutOfRange`, `wrongSpiMode`.

# Related

* [registers](/registers.md) · [measuring](/measuring.md) · [interrupts](/interrupts.md) · [wiring config](/wiring-config.md)

[^base]: ADXL34x
[^chip]: ADXL34xChip
[^transport]: ADXL34xTransport
[^exception]: ADXL34xException
