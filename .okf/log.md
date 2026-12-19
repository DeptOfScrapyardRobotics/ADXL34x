# Log

## 2026-12-19

* **Version**: 0.12.0 with the scrapyard-io 0.12 ecosystem: `version` 0.12.0, `dev-main` → `0.12.x-dev`; `gpio/*`, `venusian-voyager/*` and the `microscrap/*` suggestions `^0.12.0`; PHP `~8.4.27||^8.5.12`, the framework's floor; Pest v5, since Pest 4 does not install on PHP 8.6. The rebuild logged below as 0.11.5 was never tagged: 0.12.0 is its first release. CI is new: Ubuntu 24.04 and macOS 15, PHP 8.4, 8.5 and 8.6, NTS and ZTS. [testing](/runbooks/testing.md): the suite installs from Packagist, with no path repository. No API change.
* **Verified**: 73 passed on PHP 8.4, 8.5 and 8.6, each NTS and ZTS, on macOS, and on Ubuntu 24.04 with PHP 8.4 NTS, 8.4 ZTS and 8.5 ZTS, on `gpio/*` 0.12.1, `venusian-voyager/*` 0.12.0 and Pest 5.4.0 from Packagist. No bench was run on 0.12.

## 2026-12-15

* **Update**: 0.11.5 rebuild on `gpio/*` ^0.11.5. One `ADXL34x` driver; `ADXL343` and `ADXL345` name an `ADXL34xChip`. Every register read and write is a checked transaction through `ADXL34xTransport`; a breakout per register, a setting per value that spans registers, in g, ms and s. [overview](/overview.md), [registers](/registers.md), [measuring](/measuring.md), [interrupts](/interrupts.md), [wiring config](/wiring-config.md), both runbooks.
* **Correction**: 0.10 put Link on POWER_CTL bit 4, which is AUTO_SLEEP: `link_mode` switched auto-sleep and Link could not be reached. Link is bit 5, as in both data sheets and Linux's `adxl345.h`.
* **Correction**: 0.10's data-rate setter wrote all of BW_RATE, turning low-power mode off each time. `setDataRate()` keeps LOW_POWER.
* **Correction**: 0.10's `acceleration(CelestialBody)` multiplied g by that body's surface gravity. The chip's g is standard gravity wherever it is: `metersPerSecondSquared()` uses 9.80665 m/s², and `relativeTo(CelestialBody)` gives multiples of a body's gravity.
* **Creation**: ACT_TAP_STATUS, FIFO_CTL and FIFO_STATUS breakouts; `drain()`; `selfTest()` with the data sheets' limits scaled by the supply; `ADXL34xOffset`, `ADXL34xTapDetection`, `ADXL34xActivityDetection`, `ADXL34xFreeFallDetection`.
* **Update**: interrupts: wired pins that wake the loop wake it; sampled and unwired pins get a `<name>.sampler` timer; every event is mailed as `<source>.<function>` and carries ACT_TAP_STATUS and, for DATA_READY, WATERMARK and OVERRUN, the samples that cleared it. `attach()` and `detach()` replace `every()` and `stop()`.
* **Removal**: the copied `ADXL343/` and `ADXL345/` trees, the magic properties (`$adxl->fsr = …`), `ADXL34xCatalogIc`, `ADXL34xDataTransport`; the connecting, reading, chip settings and configuration concepts, folded into the new ones. Rate cases are fully uppercase: `HZ_12_5`, not `HZ12p5`.
* **Verified**: the suite on PHP 8.4 NTS, 8.4 ZTS and 8.5. Live: the ADXL343 on the Pi Zero 2 W over I2C, INT1 on GPIO12; the ADXL345 on the FT232H over SPI, INT1 and INT2 on C0 and C1.

## 2026-10-04

* **Update**: 0.10 port. Overview: requires the 0.10 split components plus `venusian-voyager/contracts` and `vessel`; boot waits for the first fresh sample; new exceptions.
* **Creation**: connecting rewritten for `conjure()` and the `i2c()` / `spi()` factories (SPI mode 3, ≤ 5 MHz, shared buses, INT pins after the bus).
* **Update**: interrupts: `every(Loop, interval)` loop timer and `stop()` replace the dock recurrence; shared-INT-line note resolved by gpio/digital's per-pin queue; live reference from both benches.
* **Update**: chip settings: `SLEEP_3HZ` renamed `SLEEP_1HZ`. Configuration: `spi.speed`, `protocol`, conjure semantics.
* **Deprecation**: `dock-sampling` removed: 0.10 has no dock. The 0.8 bundle's separate warning notes folded into reading, chip settings and interrupts.
* **Creation**: [hardware smoke](/runbooks/hardware-smoke.md) runbook.
