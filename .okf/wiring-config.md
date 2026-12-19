---
type: Reference
title: Wiring config
description: circuits.adxl343 and circuits.adxl345 keys, the i2c() and spi() factories, SPI mode 3, INT pins, provider merge and publish tag.
resource: config/
tags: [config, conjure, i2c, spi, factory, provider]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T12:00:00Z }
sources:
  - id: factory
    resource: src/Concerns/ConjuresADXL34x.php
    title: ConjuresADXL34x
  - id: provider
    resource: src/Providers/ADXL34xServiceProvider.php
    title: ADXL34xServiceProvider
  - id: config
    resource: config/adxl345.php
    title: config/adxl345.php
---

# Keys

One file per chip, `config/adxl343.php` and `config/adxl345.php`, each with `default_config` and two entries, `i2c` and `spi`. An entry's keys are exactly its factory's parameters; the catalog calls the factory the entry is named for, or the one its `protocol` key names.[^factory]

| Key | `i2c` | `spi` | Default |
|---|---|---|---|
| `driver`, `device` | the bus | the bus | `'none'`, `''` |
| `slave` | `0x53`, or `0x1D` with ALT ADDRESS high | | `0x53` |
| `chip_select`, `speed` | | the chip select; its clock, 1 Hz to 5 MHz | `0`, 5 MHz |
| `int1`, `int2` | `enabled`, `driver`, `device`, `pin` | the same | not enabled |
| `range` | ±g: 2, 4, 8, 16 | | 2 |
| `rate` | Hz, 0.10 to 3200 | | 100 |
| `full_resolution`, `low_power` | DATA_FORMAT and BW_RATE bits | | true, false |
| `supply_volts` | VS, which the self-test limits scale with | | 3.3 |

`boot_now` (default true) is a factory parameter too.

# Factories

`i2c()` resolves `gpio.i2c`, shares a bus the app already connected or connects it, and takes the slave. `spi()` resolves `gpio.spi`; a bus not yet connected opens in mode 3 at `speed`, the only mode the chips answer in. A bus another chip already opened in another mode is refused with `wrongSpiMode`: put the other chip in mode 3 too. The chip select is clocked at `speed` whatever the bus runs at.

The INT pins are taken after the bus, through `gpio.digital`, as inputs. A pin left `enabled => false` is not taken, and the dispatcher checks INT_SOURCE for whatever is routed to it.

# Provider

`register()` merges each file under `circuits.<slug>`. `boot()` publishes both under the `adxl34x-config` tag to `config/circuits/<slug>.php`, and, when `circuit` is bound, catalogs `adxl343` and `adxl345`.[^provider]

# Related

* [overview](/overview.md) · [interrupts](/interrupts.md)

[^factory]: ConjuresADXL34x
[^provider]: ADXL34xServiceProvider
[^config]: config/adxl345.php
