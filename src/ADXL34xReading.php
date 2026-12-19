<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Breakouts\ADXL34xDataFormat;
use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\CelestialBody;

/** One sample, in g. */
final readonly class ADXL34xReading
{
    public function __construct(
        public float $x,
        public float $y,
        public float $z,
    ) {}

    /** DATAX0 to DATAZ1 as the chip formats them. */
    public static function fromBytes(string $bytes, ADXL34xDataFormat $format): static
    {
        $b = array_values(unpack('C6', $bytes));
        $scale = $format->scale();

        return new static(
            $format->counts($b[0], $b[1]) * $scale,
            $format->counts($b[2], $b[3]) * $scale,
            $format->counts($b[4], $b[5]) * $scale,
        );
    }

    /**
     * In m/s². The chip's g is standard gravity, 9.80665 m/s² by definition, wherever the chip is.
     *
     * @return array{x: float, y: float, z: float}
     */
    public function metersPerSecondSquared(): array
    {
        return ['x' => $this->x * 9.80665, 'y' => $this->y * 9.80665, 'z' => $this->z * 9.80665];
    }

    /**
     * In multiples of $body's surface gravity: at rest on the Moon, the vertical axis reads 1.
     *
     * @return array{x: float, y: float, z: float}
     */
    public function relativeTo(CelestialBody $body): array
    {
        $scale = 9.80665 / $body->gravity();

        return ['x' => $this->x * $scale, 'y' => $this->y * $scale, 'z' => $this->z * $scale];
    }

    /** The length of the vector in g: 1 at rest on Earth. */
    public function magnitude(): float
    {
        return sqrt($this->x ** 2 + $this->y ** 2 + $this->z ** 2);
    }

    /** @return array{x: float, y: float, z: float} */
    public function toArray(): array
    {
        return ['x' => $this->x, 'y' => $this->y, 'z' => $this->z];
    }

    /** The average of several, axis by axis. */
    public static function mean(self ...$readings): static
    {
        [$x, $y, $z] = [0.0, 0.0, 0.0];

        foreach ($readings as $reading) {
            [$x, $y, $z] = [$x + $reading->x, $y + $reading->y, $z + $reading->z];
        }

        $n = count($readings);

        return new static($x / $n, $y / $n, $z / $n);
    }
}
