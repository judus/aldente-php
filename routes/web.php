<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\Laravel\Http\Controllers\ResultController;
use Maduser\Aldente\Laravel\Http\Controllers\RunController;
use Maduser\Aldente\Laravel\Http\Controllers\SourceController;
use Maduser\Aldente\Laravel\Http\Controllers\StudioController;
use Maduser\Aldente\Laravel\Http\Controllers\WorkflowController;
use Maduser\Aldente\Laravel\Http\Controllers\WorkspaceController;
use Maduser\Aldente\Laravel\Http\Middleware\Principal;
use Maduser\Aldente\Laravel\Http\Middleware\WorkflowKey;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteServer;

$prefix = config('aldente.prefix');
$middleware = config('aldente.middleware');
if (! is_string($prefix) || trim($prefix, ' /') === '') {
    throw new StudioConfigurationException('aldente.prefix must be a non-empty route prefix');
}
if (! is_array($middleware) || ! array_is_list($middleware) || array_filter($middleware, 'is_string') !== $middleware) {
    throw new StudioConfigurationException('aldente.middleware must be a list of middleware names');
}

Route::prefix($prefix)->name('aldente.')->group(function () use ($middleware) {
    Route::get('assets/{file}', [StudioController::class, 'asset'])->where('file', '[A-Za-z0-9_-]+\.(js|css)')->name('asset');
    Route::middleware(['web', ...$middleware, Principal::class])->group(function () {
        Route::get('/', [StudioController::class, 'index'])->name('studio');
        Route::get('sources/{name}', [SourceController::class, 'show'])->where('name', '[A-Z][A-Za-z0-9]{0,55}')->name('sources.show');
        Route::put('sources/{name}', [SourceController::class, 'save'])->where('name', '[A-Z][A-Za-z0-9]{0,55}')->name('sources.save');
        Route::get('catalog', [StudioController::class, 'catalog'])->name('catalog');
        Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace');
        Route::put('workspace', [WorkspaceController::class, 'save'])->name('save');
        Route::post('results/check', [ResultController::class, 'check']);
        Route::get('results', [ResultController::class, 'index']);
        Route::get('results/{uuid}/{kind}', [ResultController::class, 'download'])->whereUuid('uuid')->whereIn('kind', ['file', 'workflow']);
        Route::post('runs', [RunController::class, 'submit']);
        Route::get('runs', [RunController::class, 'index']);
        Route::get('runs/{uuid}/previews/{preview}', [RunController::class, 'pdf'])->whereUuid('uuid')->whereUuid('preview');
        Route::get('runs/{uuid}', [RunController::class, 'show'])->whereUuid('uuid');
        Route::post('runs/{uuid}/{action}', [RunController::class, 'command'])->whereUuid('uuid')->whereIn('action', ['pause', 'resume', 'step', 'cancel', 'breakpoints']);
        Route::match(['POST', 'DELETE'], 'workflows/{workflow}/key', [WorkflowController::class, 'key'])->whereUuid('workflow');
    });
    Route::prefix('api')->middleware(WorkflowKey::class)->group(function () {
        Route::get('workflows', [WorkflowController::class, 'index']);
        Route::get('workflows/{workflow}/schema', [WorkflowController::class, 'schema'])->whereUuid('workflow');
        Route::post('workflows/{workflow}/runs', [RunController::class, 'submit'])->whereUuid('workflow');
        Route::get('runs/{uuid}', [RunController::class, 'show'])->whereUuid('uuid');
        Route::get('runs/{uuid}/events', [RunController::class, 'events'])->whereUuid('uuid');
        Route::get('runs/{uuid}/outputs', [RunController::class, 'outputs'])->whereUuid('uuid');
        Route::post('runs/{uuid}/{action}', [RunController::class, 'command'])->whereUuid('uuid')->whereIn('action', ['cancel', 'pause', 'resume', 'step']);
    });
});

$mcp = config('aldente.mcp_middleware');
if (! is_array($mcp) || ! array_is_list($mcp) || array_filter($mcp, 'is_string') !== $mcp) {
    throw new StudioConfigurationException('Invalid MCP middleware list.');
}
if ($mcp !== []) {
    Mcp::web($prefix.'/mcp', AldenteServer::class)
        ->middleware([...$mcp, Principal::class, 'can:'.Ability::Read->value])->name('aldente.mcp');
}
