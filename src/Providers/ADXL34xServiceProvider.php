<?php

namespace DeptOfScrapyardRobotics\Sensors\ADXL34x\Providers;

use DeptOfScrapyardRobotics\Sensors\ADXL34x\Enums\ADXL34xChip;
use Voyager\NutsAndBolts\ServiceProvider;

class ADXL34xServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (ADXL34xChip::cases() as $chip) {
            $this->mergeConfigFrom($this->config($chip), "circuits.{$chip->value}");
        }
    }

    public function boot(): void
    {
        $this->publishes(array_combine(
            array_map($this->config(...), ADXL34xChip::cases()),
            array_map(fn (ADXL34xChip $chip): string => $this->app->configPath("circuits/{$chip->value}.php"), ADXL34xChip::cases()),
        ), 'adxl34x-config');

        // With the GPIO catalog installed, each chip is conjurable by slug: app('circuit')->conjure('adxl343').
        if ($this->app->isBound('circuit')) {
            $catalog = $this->app->make('circuit');

            foreach (ADXL34xChip::cases() as $chip) {
                $catalog->addCircuit($chip->value, $chip->class());
            }
        }
    }

    private function config(ADXL34xChip $chip): string
    {
        return dirname(__DIR__, 2)."/config/{$chip->value}.php";
    }
}
