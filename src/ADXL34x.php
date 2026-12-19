<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xBandwidthRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xDataFormat;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xFifoControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xFifoStatus;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptFunctions;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xInterruptMap;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xPowerControl;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xTapStatus;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Concerns\ConjuresADXL34x;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xAxis;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xChip;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xDataRate;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xFifoMode;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRange;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xRegister;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xTiming;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\AxisOrientation;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xActivityDetection;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xFreeFallDetection;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xOffset;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xSetting;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Settings\ADXL34xTapDetection;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Transports\ADXL34xTransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Sensor;
use GeneralPurposeIO\IntegratedCircuits\Bootable;

/**
 * An Analog Devices three-axis accelerometer, the ADXL343 or the ADXL345, over I2C or SPI.
 *
 * The driver is the chip's only writer, so it keeps what it last wrote to DATA_FORMAT, BW_RATE, INT_ENABLE, INT_MAP
 * and FIFO_CTL, and measure() is a single six-byte read. Each getter named for a register reads the chip and keeps
 * what it read.
 */
abstract class ADXL34x extends Bootable implements Sensor
{
    use ConjuresADXL34x;

    private ?ADXL34xDataFormat $format = null;

    private ?ADXL34xBandwidthRate $rate = null;

    private ?ADXL34xInterruptFunctions $enabled = null;

    private ?ADXL34xInterruptMap $map = null;

    private ?ADXL34xFifoControl $fifo = null;

    private ?ADXL34xInterrupts $interrupts = null;

    /**
     * @param  ADXL34xDataFormat  $boot_format  what boot writes to DATA_FORMAT
     * @param  ADXL34xBandwidthRate  $boot_rate  what boot writes to BW_RATE
     * @param  float  $supply_volts  VS, which the self-test limits scale with
     */
    public function __construct(
        protected readonly ADXL34xTransport $transport,
        protected readonly ADXL34xDataFormat $boot_format = new ADXL34xDataFormat(full_resolution: true),
        protected readonly ADXL34xBandwidthRate $boot_rate = new ADXL34xBandwidthRate,
        public readonly float $supply_volts = 3.3,
        bool $boot_now = false,
    ) {
        parent::__construct($boot_now);
    }

    abstract public function chip(): ADXL34xChip;

    public function transport(): ADXL34xTransport
    {
        return $this->transport;
    }

    /** One sample in g, from one six-byte read. */
    public function measure(): ADXL34xReading
    {
        return ADXL34xReading::fromBytes($this->transport->read(ADXL34xRegister::DATAX0, 6), $this->format());
    }

    /**
     * The next sample the chip takes after this call, waiting for DATA_READY. Reading INT_SOURCE clears the latched
     * tap, activity and free-fall bits, so a dispatcher on the same chip may miss one that fires meanwhile.
     *
     * @param  int|null  $budget_us  how long to wait; two sample periods and the turn-on time when null
     *
     * @throws ADXL34xException when no sample comes in time
     */
    public function awaitSample(?int $budget_us = null): ADXL34xReading
    {
        $rate = $this->rate()->rate;
        $budget_us ??= 2 * $rate->periodMicroseconds() + 2 * ADXL34xTiming::TURN_ON_EXTRA->value;
        $deadline = hrtime(true) + $budget_us * 1000;

        while (! $this->interruptSource()->data_ready) {
            if (hrtime(true) >= $deadline) {
                throw ADXL34xException::noSample($rate->hz(), $budget_us);
            }

            usleep(ADXL34xTiming::POLL->value);
        }

        return $this->measure();
    }

    /**
     * Everything waiting in the FIFO, oldest first: FIFO_STATUS, then every entry in one transaction. In bypass mode,
     * the one sample in the data registers.
     *
     * @return list<ADXL34xReading>
     */
    public function drain(): array
    {
        if ($this->fifo()->mode === ADXL34xFifoMode::BYPASS) {
            return [$this->measure()];
        }

        $format = $this->format();

        return array_map(
            fn (string $bytes): ADXL34xReading => ADXL34xReading::fromBytes($bytes, $format),
            $this->transport->drain($this->fifoStatus()->entries),
        );
    }

    /**
     * Turns the self-test force on and off and judges the change against the data sheets' limits at $supply_volts.
     * It runs at 100 Hz, normal power, ±16 g at full resolution, with interrupts off and the FIFO bypassed, averaging
     * $samples samples each way after letting four settle; then puts every setting back. The FIFO's contents are lost.
     *
     * @throws ADXL34xException when the chip stops sampling, or $supply_volts is outside 2.0 V to 3.6 V
     */
    public function selfTest(?float $supply_volts = null, int $samples = 32): ADXL34xSelfTest
    {
        $supply_volts ??= $this->supply_volts;
        ADXL34xAxis::X->selfTestFactor($supply_volts); // refuses a supply the limits do not cover, before the chip is touched
        [$format, $rate, $enabled, $fifo] = [$this->format(), $this->rate(), $this->enabled(), $this->fifo()];
        $test = new ADXL34xDataFormat(ADXL34xRange::G16, full_resolution: true, interrupts_active_low: $format->interrupts_active_low);

        try {
            $this->transport->batch(function () use ($test): void {
                $this->setEnabledInterrupts(ADXL34xInterruptFunctions::none());
                $this->setFifoControl(ADXL34xFifoControl::none());
                $this->setBandwidthRate(new ADXL34xBandwidthRate(ADXL34xDataRate::HZ_100));
                $this->setDataFormat($test);
            });
            $off = $this->settledMean($samples);
            $this->setDataFormat($test->withSelfTest(true));
            $on = $this->settledMean($samples);
        } finally {
            $this->setDataFormat($test);
            $this->settledMean(0);
            $this->transport->batch(function () use ($format, $rate, $fifo, $enabled): void {
                $this->setDataFormat($format);
                $this->setBandwidthRate($rate);
                $this->setFifoControl($fifo);
                $this->setEnabledInterrupts($enabled);
            });
        }

        $counts = fn (float $g): float => $g / $test->scale();

        return new ADXL34xSelfTest([
            ADXL34xAxis::X->value => $counts($on->x - $off->x),
            ADXL34xAxis::Y->value => $counts($on->y - $off->y),
            ADXL34xAxis::Z->value => $counts($on->z - $off->z),
        ], $supply_volts);
    }

    /**
     * Sets the offsets so that, held still with $vertical up, the chip reads 1 g on that axis and 0 g on the others.
     *
     * @throws ADXL34xException when the chip stops sampling
     */
    public function calibrate(AxisOrientation $vertical = AxisOrientation::Z, int $samples = 32): ADXL34xOffset
    {
        $mean = $this->settledMean($samples);
        $expected = fn (AxisOrientation $up, AxisOrientation $down): float => match ($vertical) {
            $up => 1.0,
            $down => -1.0,
            default => 0.0,
        };

        $offset = $this->offset()->plus(
            $expected(AxisOrientation::X, AxisOrientation::X_INVERTED) - $mean->x,
            $expected(AxisOrientation::Y, AxisOrientation::Y_INVERTED) - $mean->y,
            $expected(AxisOrientation::Z, AxisOrientation::Z_INVERTED) - $mean->z,
        );
        $this->setOffset($offset);

        return $offset;
    }

    public function deviceId(): int
    {
        return ord($this->transport->read(ADXL34xRegister::DEVID));
    }

    public function powerControl(): ADXL34xPowerControl
    {
        return ADXL34xPowerControl::fromByte(ord($this->transport->read(ADXL34xRegister::POWER_CTL)));
    }

    public function setPowerControl(ADXL34xPowerControl $power): void
    {
        $this->transport->write(ADXL34xRegister::POWER_CTL, chr($power->toByte()));
    }

    /** Measuring, or standby. */
    public function setMeasuring(bool $measuring): void
    {
        $this->setPowerControl($this->powerControl()->withMeasure($measuring));
    }

    public function bandwidthRate(): ADXL34xBandwidthRate
    {
        return $this->rate = ADXL34xBandwidthRate::fromByte(ord($this->transport->read(ADXL34xRegister::BW_RATE)));
    }

    public function setBandwidthRate(ADXL34xBandwidthRate $rate): void
    {
        $this->transport->write(ADXL34xRegister::BW_RATE, chr($rate->toByte()));
        $this->rate = $rate;
    }

    /** The output data rate, keeping LOW_POWER as it is. */
    public function setDataRate(ADXL34xDataRate $rate): void
    {
        $this->setBandwidthRate(new ADXL34xBandwidthRate($rate, $this->rate()->low_power));
    }

    public function dataFormat(): ADXL34xDataFormat
    {
        $this->format = ADXL34xDataFormat::fromByte(ord($this->transport->read(ADXL34xRegister::DATA_FORMAT)));
        $this->interrupts?->rerouted();

        return $this->format;
    }

    public function setDataFormat(ADXL34xDataFormat $format): void
    {
        $this->transport->write(ADXL34xRegister::DATA_FORMAT, chr($format->toByte()));
        $this->format = $format;
        $this->interrupts?->rerouted();
    }

    /** The range, keeping the rest of DATA_FORMAT. */
    public function setRange(ADXL34xRange $range): void
    {
        $this->setDataFormat($this->format()->withRange($range));
    }

    public function setFullResolution(bool $full_resolution): void
    {
        $this->setDataFormat($this->format()->withFullResolution($full_resolution));
    }

    public function setInterruptsActiveLow(bool $active_low): void
    {
        $this->setDataFormat($this->format()->withInterruptsActiveLow($active_low));
    }

    /** g per count, from what DATA_FORMAT was last set to or read as. */
    public function scale(): float
    {
        return $this->format()->scale();
    }

    public function enabledInterrupts(): ADXL34xInterruptFunctions
    {
        $this->enabled = ADXL34xInterruptFunctions::fromByte(ord($this->transport->read(ADXL34xRegister::INT_ENABLE)));
        $this->interrupts?->rerouted();

        return $this->enabled;
    }

    public function setEnabledInterrupts(ADXL34xInterruptFunctions $enabled): void
    {
        $this->transport->write(ADXL34xRegister::INT_ENABLE, chr($enabled->toByte()));
        $this->enabled = $enabled;
        $this->interrupts?->rerouted();
    }

    public function interruptMap(): ADXL34xInterruptMap
    {
        $this->map = ADXL34xInterruptMap::fromByte(ord($this->transport->read(ADXL34xRegister::INT_MAP)));
        $this->interrupts?->rerouted();

        return $this->map;
    }

    public function setInterruptMap(ADXL34xInterruptMap $map): void
    {
        $this->transport->write(ADXL34xRegister::INT_MAP, chr($map->toByte()));
        $this->map = $map;
        $this->interrupts?->rerouted();
    }

    /** What has fired. Reading it clears single tap, double tap, activity, inactivity and free fall. */
    public function interruptSource(): ADXL34xInterruptFunctions
    {
        return ADXL34xInterruptFunctions::fromByte(ord($this->transport->read(ADXL34xRegister::INT_SOURCE)));
    }

    /**
     * ACT_TAP_STATUS then INT_SOURCE in one transaction, in the order the data sheets ask for.
     *
     * @return array{ADXL34xTapStatus, ADXL34xInterruptFunctions}
     */
    public function tapStatusAndSource(): array
    {
        [$status, $source] = $this->transport->reads([[ADXL34xRegister::ACT_TAP_STATUS, 1], [ADXL34xRegister::INT_SOURCE, 1]]);

        return [ADXL34xTapStatus::fromByte(ord($status)), ADXL34xInterruptFunctions::fromByte(ord($source))];
    }

    public function tapStatus(): ADXL34xTapStatus
    {
        return ADXL34xTapStatus::fromByte(ord($this->transport->read(ADXL34xRegister::ACT_TAP_STATUS)));
    }

    public function fifoControl(): ADXL34xFifoControl
    {
        return $this->fifo = ADXL34xFifoControl::fromByte(ord($this->transport->read(ADXL34xRegister::FIFO_CTL)));
    }

    /** Setting bypass empties the FIFO. */
    public function setFifoControl(ADXL34xFifoControl $fifo): void
    {
        $this->transport->write(ADXL34xRegister::FIFO_CTL, chr($fifo->toByte()));
        $this->fifo = $fifo;
    }

    public function fifoStatus(): ADXL34xFifoStatus
    {
        return ADXL34xFifoStatus::fromByte(ord($this->transport->read(ADXL34xRegister::FIFO_STATUS)));
    }

    public function offset(): ADXL34xOffset
    {
        return $this->readSetting(ADXL34xOffset::class);
    }

    public function setOffset(ADXL34xOffset $offset): void
    {
        $this->transport->writes($offset->toRuns());
    }

    public function tapDetection(): ADXL34xTapDetection
    {
        return $this->readSetting(ADXL34xTapDetection::class);
    }

    public function setTapDetection(ADXL34xTapDetection $tap): void
    {
        $this->transport->writes($tap->toRuns());
    }

    public function activityDetection(): ADXL34xActivityDetection
    {
        return $this->readSetting(ADXL34xActivityDetection::class);
    }

    public function setActivityDetection(ADXL34xActivityDetection $activity): void
    {
        $this->transport->writes($activity->toRuns());
    }

    public function freeFallDetection(): ADXL34xFreeFallDetection
    {
        return $this->readSetting(ADXL34xFreeFallDetection::class);
    }

    public function setFreeFallDetection(ADXL34xFreeFallDetection $free_fall): void
    {
        $this->transport->writes($free_fall->toRuns());
    }

    /**
     * Enable mask and line map, from the bus only the first time.
     *
     * @return array{ADXL34xInterruptFunctions, ADXL34xInterruptMap}
     */
    public function interruptRouting(): array
    {
        return [$this->enabled(), $this->map()];
    }

    /** INT_INVERT, from the bus only the first time. */
    public function interruptsActiveLow(): bool
    {
        return $this->format()->interrupts_active_low;
    }

    /** The FIFO mode, from the bus only the first time. */
    public function fifoMode(): ADXL34xFifoMode
    {
        return $this->fifo()->mode;
    }

    /** The chip's interrupt dispatcher. $name keys its mail and its place on a loop; the chip's slug when not given. */
    public function interrupts(?string $name = null): ADXL34xInterrupts
    {
        $this->interrupts ??= new ADXL34xInterrupts($this, $name ?? $this->chip()->value);

        return $this->interrupts;
    }

    /** Takes the dispatcher off its loop and releases the INT pins. The bus connection belongs to its driver. */
    public function close(): void
    {
        $this->interrupts?->detach();
        $this->transport->close();
    }

    /**
     * Checks DEVID, then in standby clears the interrupt routing and the FIFO and writes the rate and format, and
     * starts measuring. The data registers hold the last sample before standby, or zeros, until the first conversion
     * one period and 1.1 ms after Measure; boot reads them once, which clears a leftover DATA_READY, and returns on
     * the first fresh sample.
     *
     * @throws ADXL34xException when the chip is not there, is not this chip, or takes no sample
     */
    protected function _boot(): void
    {
        if (($id = $this->deviceId()) !== $this->chip()->deviceId()) {
            throw ADXL34xException::invalidChipId($id, $this->chip()->deviceId());
        }

        $this->transport->batch(function (): void {
            $this->setPowerControl(ADXL34xPowerControl::none());
            $this->setEnabledInterrupts(ADXL34xInterruptFunctions::none());
            $this->setInterruptMap(ADXL34xInterruptMap::none());
            $this->setFifoControl(ADXL34xFifoControl::none());
            $this->setBandwidthRate($this->boot_rate);
            $this->setDataFormat($this->boot_format);
            $this->setPowerControl(ADXL34xPowerControl::measuring());
            $this->transport->read(ADXL34xRegister::DATAX0, 6);
        });

        $this->awaitSample();
    }

    private function format(): ADXL34xDataFormat
    {
        return $this->format ?? $this->dataFormat();
    }

    private function rate(): ADXL34xBandwidthRate
    {
        return $this->rate ?? $this->bandwidthRate();
    }

    private function enabled(): ADXL34xInterruptFunctions
    {
        return $this->enabled ?? $this->enabledInterrupts();
    }

    private function map(): ADXL34xInterruptMap
    {
        return $this->map ?? $this->interruptMap();
    }

    private function fifo(): ADXL34xFifoControl
    {
        return $this->fifo ?? $this->fifoControl();
    }

    /** The mean of $samples fresh samples, after four for the output filter to settle. */
    private function settledMean(int $samples): ?ADXL34xReading
    {
        for ($i = 0; $i < 4; $i++) {
            $this->awaitSample();
        }

        $readings = [];

        for ($i = 0; $i < $samples; $i++) {
            $readings[] = $this->awaitSample();
        }

        return $readings === [] ? null : ADXL34xReading::mean(...$readings);
    }

    /**
     * @template T of ADXL34xSetting
     *
     * @param  class-string<T>  $setting
     * @return T
     */
    private function readSetting(string $setting): ADXL34xSetting
    {
        return $setting::fromRuns($this->transport->reads($setting::runs()));
    }
}
