<?php

declare(strict_types=1);

namespace Werft\Laravel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Werft\Graph\Catalog\Registry;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Execution\Runner;
use Werft\Laravel\Console\InstallCommand;
use Werft\Laravel\Console\MakeNodeCommand;
use Werft\Laravel\Console\WorkCommand;
use Werft\Laravel\Exceptions\StudioConfigurationException;
use Werft\Laravel\Source\SourceStore;

final class WerftServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/werft.php', 'werft');
        $this->app->scoped(SourceStore::class, static function (): SourceStore {
            $directory = config('werft.source_directory');
            if ($directory !== null && ! is_string($directory)) {
                throw new StudioConfigurationException('werft.source_directory must be a path or null');
            }

            return new SourceStore($directory);
        });
        $this->app->scoped(Registry::class, static fn (Container $app) => $app->make(SourceStore::class)->registry());
        $this->app->bind(Runner::class, static fn (Container $app) => new Runner($app->make(Compiler::class), $app->make(...)));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, MakeNodeCommand::class, WorkCommand::class]);
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'werft');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->publishes([__DIR__.'/../config/werft.php' => config_path('werft.php')], 'werft-config');
    }
}
