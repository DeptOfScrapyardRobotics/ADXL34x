# Agent guidelines — dept-of-scrapyard-robotics/adxl34x

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*` — knowledge for this package lives at the package root only. Catalog, transport, loop and adapter semantics belong to `scrapyard-io/framework`'s and Venusian's bundles; point there, do not restate them here.

## Where this package sits

`ext-chardev` / `ext-ftdi` → `microscrap/scrapyard-*` → `scrapyard-io/framework` (protocol managers, transports, transactions, the circuit catalog) → **`dept-of-scrapyard-robotics/adxl34x`** (sensor driver) → apps.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/adxl34x` **0.12.0**. PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Sensors\ADXL34x\` → `src/`.
- **Requires split components only**: `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts`, `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel`. Never `scrapyard-io/framework` or `venusian/framework`. `gpio/digital`, `gpio/i2c`, `gpio/spi`, `venusian-voyager/io-pools` and the adapters are `suggest`.
- **One driver, two chips.** `ADXL34x` holds everything; `ADXL343` and `ADXL345` only name their `ADXL34xChip`. Their register maps, reset values, device id, self-test limits and SPI protocol are the same.
- **Chip = `Bootable` + `Sensor`.** Boot checks DEVID, writes the whole set-up in one transaction, and returns on the first fresh sample. `close()` releases the INT pins only; the bus belongs to its driver.
- **Every register conversation is a checked transaction** in `ADXL34xTransport`: `read()`, `reads()`, `write()`, `writes()`, `drain()`, and `batch()` to join writes. Never call the bus's own `write()` or `read()`. I2C and SPI differ only in how a register is addressed.
- **Registers on three levels.** Level 1: a `readonly` `DataRegister` breakout per register, `fromByte()` then `toByte()` gives the byte back, `none()` is the power-on value, and a test proves both. Level 2: a setting that spans registers is one `ADXL34xSetting` in g, ms and s, read or written in one transaction. Level 3: `measure()`, `drain()`, `selfTest()`, `calibrate()`, `interrupts()`. Register steps live on `ADXL34xStep`, timings on `ADXL34xTiming`.
- **The driver is the chip's only writer.** It keeps what it wrote to DATA_FORMAT, BW_RATE, INT_ENABLE, INT_MAP and FIFO_CTL; write those only through its setters.
- **Interrupts** go through `$adxl->interrupts()`: one check reads ACT_TAP_STATUS and INT_SOURCE together; DATA_READY, WATERMARK and OVERRUN carry the samples that clear them. On a loop, pins that `WakesOnEdges` wake it; others get a `<name>.sampler` timer; every event is mail. See `.okf/interrupts.md`.
- **SPI is mode 3, ≤ 5 MHz.** `spi()` opens the bus in mode 3 and refuses a shared bus in another mode.
- **Factories are the config shape.** `ConjuresADXL34x::i2c()` and `spi()` parameters are exactly a `circuits.adxl34*.configs.*` entry's keys. A new config key = a new factory parameter, and the reverse.
- **Config** merges under `circuits.adxl343` and `circuits.adxl345`; publish tag `adxl34x-config` → `config/circuits/adxl34*.php`. Package defaults are `driver => 'none'`.
- **Exceptions** descend from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`.
- Enums FULLY UPPERCASE cases. No class constants. `is_null($x)` over `$x === null`.

## Verification

```bash
vendor/bin/pest            # a register model of the chip, fake buses and pins, a real EventLoop; no hardware
```

Run it as `.okf/runbooks/testing.md` describes, under NTS and ZTS PHP before every commit; CI runs it on Ubuntu and macOS, PHP 8.4 to 8.6, NTS and ZTS. Suites stay hardware-free; `.okf/runbooks/hardware-smoke.md` has the live checks.

Hardware truth: an ADXL343 at `0x53` on a Raspberry Pi Zero 2 W's I2C bus 1 with INT1 on GPIO12, and an ADXL345 on an FT232H over SPI, chip select 3 (D7), INT1 on C0 and INT2 on C1. A reading is proven only by those chips.
