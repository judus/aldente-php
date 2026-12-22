<?php

declare(strict_types=1);

namespace Werft\Laravel;

use Illuminate\Support\ServiceProvider;
use Werft\Graph\Catalog\Registry;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Execution\Runner;
use Werft\Laravel\Console\InstallCommand;
use Werft\Laravel\Console\MakeNodeCommand;
use Werft\Laravel\Source\SourceStore;

final class WerftServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/werft.php', 'werft');
        $this->app->scoped(SourceStore::class, fn () => new SourceStore(config('werft.source_directory')));
        $this->app->scoped(Registry::class, fn ($app) => $app->make(SourceStore::class)->registry());
        $this->app->bind(Runner::class, fn ($app) => new Runner($app->make(Compiler::class), fn (string $class) => $app->make($class)));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, MakeNodeCommand::class]);
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'werft');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->publishes([__DIR__.'/../config/werft.php' => config_path('werft.php')], 'werft-config');
    }
}
