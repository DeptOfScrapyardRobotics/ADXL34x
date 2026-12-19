---
okf_version: "0.2"
---

# dept-of-scrapyard-robotics/adxl34x

ADXL343 and ADXL345 three-axis accelerometer driver for `scrapyard-io/framework` 0.12. I2C or SPI, conjured from config, every register read and write one checked transaction, a breakout per register and one value per setting that spans registers, the FIFO drained in one transaction, self-test against the data sheets' limits, interrupts that wake the event loop and arrive as mail.

Read this index first, open only the concepts the task needs. Every concept `status: draft` until a human verifies it.

# Concepts

* [Package](overview.md) - identity, requires, classes, the two chips, boot, errors.
* [Registers](registers.md) - a breakout per register, a setting per value across registers, in g, ms and s, each one transaction.
* [Measuring](measuring.md) - measure(), awaitSample(), the FIFO and drain(), units, self-test, calibration, live timings.
* [Interrupts](interrupts.md) - enabling and routing, handlers, poll(), wait(), the event loop and mail, live timings.
* [Wiring config](wiring-config.md) - circuits.adxl343 and circuits.adxl345 keys, the i2c() and spi() factories, SPI mode 3, INT pins, provider.

# Runbooks

* [Testing](runbooks/testing.md) - the register model, fake buses and pins; Pest on PHP 8.4 to 8.6, NTS and ZTS, and the CI workflow.
* [Hardware smoke](runbooks/hardware-smoke.md) - the ADXL343 on the Pi Zero over I2C, the ADXL345 on the FT232H over SPI.

# Log

* [log.md](log.md)
