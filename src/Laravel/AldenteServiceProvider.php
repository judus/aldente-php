<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Laravel\Console\InstallCommand;
use Maduser\Aldente\Laravel\Console\MakeNodeCommand;
use Maduser\Aldente\Laravel\Console\StudioCommand;
use Maduser\Aldente\Laravel\Console\WorkCommand;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\Laravel\Source\SourceStore;

final class AldenteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/aldente.php', 'aldente');
        $this->app->scoped(SourceStore::class, static function (): SourceStore {
            $directory = config('aldente.source_directory');
            if ($directory !== null && ! is_string($directory)) {
                throw new StudioConfigurationException('aldente.source_directory must be a path or null');
            }

            return new SourceStore($directory);
        });
        $this->app->scoped(Registry::class, static fn (Container $app) => $app->make(SourceStore::class)->registry());
        $this->app->bind(Runner::class, static fn (Container $app) => new Runner($app->make(Compiler::class), $app->make(...)));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, StudioCommand::class, MakeNodeCommand::class, WorkCommand::class]);
        }
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'aldente');
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');
        $this->publishes([__DIR__.'/../../config/aldente.php' => config_path('aldente.php')], 'aldente-config');
    }
}
