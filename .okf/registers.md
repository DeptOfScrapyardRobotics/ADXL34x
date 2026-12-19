---
type: Reference
title: Registers
description: The register standard on the ADXL34x — a breakout per register, a setting per value that spans registers, in real units, each read or written in one transaction.
resource: src/Breakouts/
tags: [registers, breakouts, settings, power-ctl, bw-rate, data-format, fifo, tap, activity, free-fall, offset]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T12:00:00Z }
sources:
  - id: register
    resource: src/Enums/ADXL34xRegister.php
    title: ADXL34xRegister
  - id: step
    resource: src/Enums/ADXL34xStep.php
    title: ADXL34xStep
  - id: setting
    resource: src/Settings/ADXL34xSetting.php
    title: ADXL34xSetting
  - id: power
    resource: src/Breakouts/ADXL34xPowerControl.php
    title: ADXL34xPowerControl
---

# Level 1: one breakout per register

Addresses are `ADXL34xRegister` cases.[^register] Each breakout is a `readonly` `DataRegister` with named fields: `fromByte()`, `toByte()`, and `none()`, the register's power-on value. A test turns every byte through `fromByte()` and `toByte()` and gets it back. Changes go through `with*()` copies, so the other bits keep their values.

| Breakout | Register | Fields |
|---|---|---|
| `ADXL34xPowerControl` | POWER_CTL `0x2D` | `link`, `auto_sleep`, `measure`, `sleep`, `wakeup` (`ADXL34xWakeup`: 8, 4, 2, 1 Hz)[^power] |
| `ADXL34xBandwidthRate` | BW_RATE `0x2C` | `rate` (`ADXL34xDataRate`, 0.10 to 3200 Hz), `low_power` |
| `ADXL34xDataFormat` | DATA_FORMAT `0x31` | `range` (`ADXL34xRange`), `full_resolution`, `left_justified`, `interrupts_active_low`, `three_wire_spi`, `self_test`; `scale()`, `counts()` |
| `ADXL34xInterruptFunctions` | INT_ENABLE `0x2E`, INT_SOURCE `0x30` | the eight functions as booleans; `of()`, `has()`, `with()`, `functions()` |
| `ADXL34xInterruptMap` | INT_MAP `0x2F` | each function's `ADXL34xInterruptLine`; `lineFor()`, `with()`, `onInt2()` |
| `ADXL34xActivityControl` | ACT_INACT_CTL `0x27` | coupling (`ADXL34xCoupling` DC or AC) and axes, for activity and for inactivity |
| `ADXL34xTapAxes` | TAP_AXES `0x2A` | `x`, `y`, `z`, `suppress` |
| `ADXL34xTapStatus` | ACT_TAP_STATUS `0x2B` | which axes saw activity and taps, and `asleep` |
| `ADXL34xFifoControl` | FIFO_CTL `0x38` | `mode` (`ADXL34xFifoMode`), `samples`, `trigger` line |
| `ADXL34xFifoStatus` | FIFO_STATUS `0x39` | `entries`, `triggered` |

POWER_CTL bit 5 is Link and bit 4 AUTO_SLEEP, as in both data sheets and Linux's `adxl345.h`. BW_RATE bit 4 is LOW_POWER; `setDataRate()` keeps it.

# Level 2: one value per setting across registers

A setting is one `ADXL34xSetting`: `runs()` names the register runs it covers, `fromRuns()` and `toRuns()` convert, and the driver reads or writes all of it in one transaction.[^setting] Values are in g, ms and s; each is rounded to the register's step, and one that does not fit is refused with `settingOutOfRange`.[^step]

| Setting | Registers | Values and steps |
|---|---|---|
| `ADXL34xOffset` | OFSX, OFSY, OFSZ | `x`, `y`, `z` in g, 15.6 mg, signed |
| `ADXL34xTapDetection` | THRESH_TAP; DUR, LATENT, WINDOW; TAP_AXES | `threshold_g` 62.5 mg, `duration_ms` 0.625 ms, `latency_ms` and `window_ms` 1.25 ms, `axes`; `doubleTaps()` |
| `ADXL34xActivityDetection` | THRESH_ACT, THRESH_INACT, TIME_INACT, ACT_INACT_CTL | `activity_threshold_g`, `inactivity_threshold_g` 62.5 mg, `inactivity_seconds` 1 s, `control` |
| `ADXL34xFreeFallDetection` | THRESH_FF, TIME_FF | `threshold_g` 62.5 mg, `time_ms` 5 ms |

# Getters and setters

`ADXL34x` has a getter and a setter for each: `powerControl()`, `bandwidthRate()`, `dataFormat()`, `enabledInterrupts()`, `interruptMap()`, `interruptSource()`, `tapStatus()`, `fifoControl()`, `fifoStatus()`, `offset()`, `tapDetection()`, `activityDetection()`, `freeFallDetection()`. One-field setters build on them: `setMeasuring()`, `setDataRate()`, `setRange()`, `setFullResolution()`, `setInterruptsActiveLow()`. `tapStatusAndSource()` reads ACT_TAP_STATUS and INT_SOURCE in one transaction, since reading INT_SOURCE clears what the status explains.

Write DATA_FORMAT, BW_RATE, INT_ENABLE, INT_MAP and FIFO_CTL only through these setters: the driver keeps what it wrote there.

# Related

* [overview](/overview.md) · [measuring](/measuring.md) · [interrupts](/interrupts.md)

[^register]: ADXL34xRegister
[^step]: ADXL34xStep
[^setting]: ADXL34xSetting
[^power]: ADXL34xPowerControl
