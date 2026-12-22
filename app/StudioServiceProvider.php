<?php

declare(strict_types=1);

namespace Werft\Studio;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class StudioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        config(['werft.source_directory' => config('studio.nodes')]);
        Gate::define('werft.issueKey', fn (User $user): bool => $user->getAuthIdentifier() === 1);
        Gate::define('werft.editSource', fn (User $user): bool => PHP_SAPI === 'cli-server' && $user->getAuthIdentifier() === 1 && LocalAccess::allows(request())
        );
    }
}
