<?php

use App\Http\Controllers\ControladorAccesoCuenta;
use App\Http\Controllers\ControladorAutenticacion;
use App\Http\Controllers\ControladorUsuarios;
use Illuminate\Support\Facades\Route;

Route::view('/acceso', 'app')->name('account.access');
Route::view('/acceso/clave', 'app')->middleware(['auth', 'active'])->name('account.change-password');
Route::prefix('api')->group(function (): void {
    Route::post('access/claim', [ControladorAccesoCuenta::class, 'activar'])->middleware('throttle:10,1');
    Route::post('access/recover', [ControladorAccesoCuenta::class, 'recuperar'])->middleware('throttle:5,1');
    Route::post('access/password', [ControladorAccesoCuenta::class, 'establecerClave'])->middleware('throttle:10,1');
    Route::post('login', [ControladorAutenticacion::class, 'iniciarSesion'])->middleware('throttle:30,1')->name('auth.login');

    Route::middleware(['auth', 'active'])->group(function (): void {
        Route::get('me', [ControladorAutenticacion::class, 'cuentaActual'])->name('auth.me');
        Route::post('access/change-password', [ControladorAccesoCuenta::class, 'cambiarClave'])->middleware('throttle:5,1');
        Route::post('logout', [ControladorAutenticacion::class, 'cerrarSesion'])->name('auth.logout');

        Route::middleware('permission:usuarios.gestionar')->group(function (): void {
            Route::get('users', [ControladorUsuarios::class, 'listar'])->name('users.index');
            Route::post('users', [ControladorUsuarios::class, 'guardar'])->name('users.store');
            Route::put('users/{usuario}', [ControladorUsuarios::class, 'actualizar'])->name('users.update');
            Route::post('users/{usuario}/invite', [ControladorUsuarios::class, 'volverAInvitar'])->middleware('throttle:10,1');
        });
    });
});
