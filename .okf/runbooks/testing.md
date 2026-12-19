---
type: Runbook
title: Testing
description: The suite on a register model of the chip, fake buses and pins and a real event loop, on the published 0.12 components; CI on Ubuntu and macOS.
tags: [testing, pest, ci]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-19T17:30:00Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: support
    resource: tests/Support/
    title: tests/Support
  - id: composer
    resource: composer.json
    title: Package manifest
---

# Rule

No hardware. `tests/Support` holds a register model of the chip that answers the way the data sheets say, I2C and SPI buses over it that implement `Transacts` and record each transaction, INT pins, one of which wakes a real `EventLoop` through a stream, and the three connection drivers the factories resolve. Tests count transactions, so a setting that should be one write is checked to be one.

Each breakout has a byte round trip over all 256 values; `none()` is checked against each register's power-on value.

# Running it

The `gpio/*` and `venusian-voyager/*` 0.12 components are on Packagist, so the suite needs no path repository:

* `composer update`, then `vendor/bin/pest`, both with the PHP under test. A release covers PHP 8.4, 8.5 and 8.6, each NTS and ZTS. Composer resolves for the PHP that runs it, so update again when the series changes.
* Afterwards delete `vendor/` and `composer.lock`: the repo keeps neither. A scratch copy keeps them out of it; make the copy from the working tree (rsync or cp), not `git archive`: `.gitattributes` export-ignores `tests/`, so an archive has no suite.

# CI

`.github/workflows/tests.yml` runs the suite on every push and pull request: Ubuntu 24.04 and macOS 15, PHP 8.4, 8.5 and 8.6, NTS and ZTS. On Ubuntu the PHP comes from packages.sury.org and the thread-safe one from the php-io-extensions apt repository; on macOS from Homebrew and, thread-safe, from shivammathur/php. No extension is installed: the suite needs none.

# Related

* [hardware smoke](/runbooks/hardware-smoke.md)
