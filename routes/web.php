<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Werft\Laravel\Principal;
use Werft\Laravel\StudioController;
use Werft\Laravel\WorkspaceController;

Route::prefix(config('werft.prefix'))->name('werft.')->group(function () {
    Route::get('assets/{file}', [StudioController::class, 'asset'])->where('file', '[A-Za-z0-9_-]+\.(js|css)')->name('asset');
    Route::middleware(['web', ...config('werft.middleware'), Principal::class])->group(function () {
        Route::get('/', [StudioController::class, 'index'])->name('studio');
        Route::get('catalog', [StudioController::class, 'catalog'])->name('catalog');
        Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace');
        Route::put('workspace', [WorkspaceController::class, 'save'])->name('save');
        Route::post('runs', [StudioController::class, 'run'])->name('run');
    });
});
