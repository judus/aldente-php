<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Maduser\Aldente\Studio\Http\Controllers\AccountController;

Route::get('/', [AccountController::class, 'index'])->name('login');
Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:8,1')->name('account.sign-in');
Route::post('/logout', [AccountController::class, 'logout'])->middleware('auth')->name('account.sign-out');
