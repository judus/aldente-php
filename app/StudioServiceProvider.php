<?php

declare(strict_types=1);

namespace Werft\Studio;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Nodes\AiRequest;
use Werft\Laravel\Nodes\DatabaseQuery;
use Werft\Studio\Console\McpKey;
use Werft\Studio\Http\LocalAccess;

final class StudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The package reads its route middleware when providers boot.
        config([
            'sanctum.routes' => false,
            'sanctum.guard' => [],
            'werft.mcp_middleware' => ['auth:sanctum', 'throttle:120,1'],
        ]);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([McpKey::class]);
        }
        foreach (Ability::cases() as $ability) {
            Gate::define($ability, static fn (User $user): bool => $user->getAuthIdentifier() === 1
                && LocalAccess::allows(request())
                && $user->currentAccessToken() instanceof PersonalAccessToken
                && $user->tokenCan($ability->tokenScope())
            );
        }
        if (! App::configurationIsCached()) {
            config([
                'werft.source_directory' => config('studio.nodes'),
                'werft.databases' => config('studio.databases'),
                'werft.ai_services' => config('studio.ai_services'),
            ]);
            Config::push('werft.nodes', DatabaseQuery::class);
            Config::push('werft.nodes', AiRequest::class);
        }
        Gate::define('werft.issueKey', fn (User $user): bool => $user->getAuthIdentifier() === 1);
        Gate::define('werft.editSource', fn (User $user): bool => PHP_SAPI === 'cli-server' && $user->getAuthIdentifier() === 1 && LocalAccess::allows(request())
        );
    }
}
