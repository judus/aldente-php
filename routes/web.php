<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Werft\Laravel\Http\Controllers\SourceController;
use Werft\Laravel\Http\Controllers\StudioController;
use Werft\Laravel\Http\Controllers\WorkspaceController;
use Werft\Laravel\Http\Middleware\Principal;

Route::prefix(config('werft.prefix'))->name('werft.')->group(function () {
    Route::get('assets/{file}', [StudioController::class, 'asset'])->where('file', '[A-Za-z0-9_-]+\.(js|css)')->name('asset');
    Route::middleware(['web', ...config('werft.middleware'), Principal::class])->group(function () {
        Route::get('/', [StudioController::class, 'index'])->name('studio');
        Route::get('sources/{name}', [SourceController::class, 'show'])->where('name', '[A-Z][A-Za-z0-9]{0,55}')->name('sources.show');
        Route::put('sources/{name}', [SourceController::class, 'save'])->where('name', '[A-Z][A-Za-z0-9]{0,55}')->name('sources.save');
        Route::get('catalog', [StudioController::class, 'catalog'])->name('catalog');
        Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace');
        Route::put('workspace', [WorkspaceController::class, 'save'])->name('save');
        Route::post('runs', [StudioController::class, 'run'])->name('run');
    });
});
