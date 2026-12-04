<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountAccessController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::view('/acceso', 'app')->name('account.access');
Route::prefix('api')->group(function (): void {
    Route::post('access/claim', [AccountAccessController::class, 'claim'])->middleware('throttle:10,1');
    Route::post('access/recover', [AccountAccessController::class, 'recover'])->middleware('throttle:5,1');
    Route::post('access/password', [AccountAccessController::class, 'password'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('auth.login');

    Route::middleware(['auth', 'active'])->group(function (): void {
        Route::get('me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::middleware('permission:users.manage')->group(function (): void {
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('users/{user}/invite', [UserController::class, 'reinvite'])->middleware('throttle:10,1');
        });
    });
});
