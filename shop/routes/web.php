<?php

declare(strict_types=1);

use App\Http\LoginController;
use Illuminate\Support\Facades\Route;

// Each module loads its own routes. Only signing in is shared.
Route::get('/control/login', [LoginController::class, 'show'])->name('login');
Route::post('/control/login', [LoginController::class, 'login'])->middleware('throttle:login');
Route::post('/control/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');
