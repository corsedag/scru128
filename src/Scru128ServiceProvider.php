<?php

declare(strict_types=1);

namespace Corsedag\Scru128;

use Illuminate\Support\ServiceProvider;

class Scru128ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/scru128.php', 'scru128');

        $this->app->singleton(Scru128Generator::class, function ($app): Scru128Generator {
            $cfg = $app['config']['scru128'];
            return new Scru128Generator($cfg['rollback_allowance'] ?? 10_000);
        });

        $this->app->alias(Scru128Generator::class, 'scru128');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/scru128.php' => config_path('scru128.php'),
            ], 'scru128-config');
        }
    }
}
