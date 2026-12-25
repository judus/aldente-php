<?php

declare(strict_types=1);

namespace Maduser\Aldente\Studio;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Maduser\Aldente\Graph\Nodes\Text\ChangeCase;
use Maduser\Aldente\Laravel\Ai\WorkflowNodes;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Nodes\AiRequest;
use Maduser\Aldente\Laravel\Nodes\DatabaseQuery;
use Maduser\Aldente\Studio\Console\McpKey;
use Maduser\Aldente\Studio\Http\LocalAccess;

final class StudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The package reads its route middleware when providers boot.
        config([
            'sanctum.routes' => false,
            'sanctum.guard' => [],
            'aldente.mcp_middleware' => ['auth:sanctum', 'throttle:120,1'],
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
                'aldente.source_directory' => config('studio.nodes'),
                'aldente.databases' => config('studio.databases'),
                'aldente.document_root' => storage_path('app/documents'),
                'aldente.web_hosts' => config('studio.web_hosts'),
                'aldente.tool_nodes' => [ChangeCase::class],
                'aldente.ai_services' => config('studio.ai_services'),
            ]);
            Config::push('aldente.nodes', DatabaseQuery::class);
            Config::push('aldente.nodes', AiRequest::class);
            foreach ([...WorkflowNodes::AGENTS, ...WorkflowNodes::DOCUMENTS, ...WorkflowNodes::CV] as $node) {
                Config::push('aldente.nodes', $node);
            }
        }
        Gate::define('aldente.issueKey', fn (User $user): bool => $user->getAuthIdentifier() === 1);
        Gate::define('aldente.editSource', fn (User $user): bool => PHP_SAPI === 'cli-server' && $user->getAuthIdentifier() === 1 && LocalAccess::allows(request())
        );
    }
}
