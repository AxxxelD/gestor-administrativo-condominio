<?php

use App\Http\Controllers\ControladorComunicaciones;
use App\Http\Controllers\ControladorComunidad;
use App\Http\Controllers\ControladorConfiguracion;
use App\Http\Controllers\ControladorContabilidad;
use App\Http\Controllers\ControladorDocumentos;
use App\Http\Controllers\ControladorGmail;
use App\Http\Controllers\ControladorPanel;
use App\Http\Controllers\ControladorReportesPago;
use App\Http\Controllers\ControladorResidentes;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app')->name('home');
Route::view('/login', 'app')->name('login');
Route::get('/api/condominium', ControladorConfiguracion::class);
require __DIR__.'/auth.php';

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/api/workspace', ControladorPanel::class);
    Route::get('/api/resident', ControladorResidentes::class);
    Route::post('/api/payment-submissions', [ControladorReportesPago::class, 'guardar'])->middleware('throttle:20,1');
    Route::post('/api/payment-submissions/{reporte}/review', [ControladorReportesPago::class, 'revisar']);
    Route::get('/api/payment-submissions/{reporte}/proof', [ControladorReportesPago::class, 'comprobante']);
    Route::get('/documents/credits/{credito}', [ControladorDocumentos::class, 'recibo'])->name('documents.receipt');
    Route::post('/api/properties', [ControladorComunidad::class, 'inmueble']);
    Route::put('/api/properties/{inmueble}', [ControladorComunidad::class, 'inmueble']);
    Route::post('/api/properties/{inmueble}/opening', [ControladorComunidad::class, 'saldoInicial']);
    Route::get('/api/properties/{inmueble}/statement', [ControladorComunidad::class, 'estadoCuenta']);
    Route::post('/api/people', [ControladorComunidad::class, 'persona']);
    Route::put('/api/people/{persona}', [ControladorComunidad::class, 'persona']);
    Route::post('/api/occupancies', [ControladorComunidad::class, 'ocupacion']);
    Route::put('/api/occupancies/{ocupacion}', [ControladorComunidad::class, 'ocupacion']);
    Route::post('/api/periods', [ControladorContabilidad::class, 'periodo']);
    Route::post('/api/periods/{periodo}/load-recurring', [ControladorContabilidad::class, 'cargarHabituales']);
    Route::post('/api/periods/{periodo}/items', [ControladorContabilidad::class, 'partida']);
    Route::post('/api/periods/{periodo}/issue', [ControladorContabilidad::class, 'emitir']);
    Route::put('/api/items/{item}', [ControladorContabilidad::class, 'actualizarPartida']);
    Route::delete('/api/items/{item}', [ControladorContabilidad::class, 'eliminarPartida']);
    Route::post('/api/items/{item}/attachment', [ControladorContabilidad::class, 'adjuntar']);
    Route::get('/api/items/{item}/attachment', [ControladorContabilidad::class, 'descargarAdjunto']);
    Route::post('/api/templates', [ControladorContabilidad::class, 'plantilla']);
    Route::put('/api/templates/{plantilla}', [ControladorContabilidad::class, 'plantilla']);
    Route::post('/api/banks', [ControladorContabilidad::class, 'cuentaBancaria']);
    Route::post('/api/payments', [ControladorContabilidad::class, 'pago']);
    Route::post('/api/payments/{pago}/void', [ControladorContabilidad::class, 'anularPago']);
    Route::post('/api/expenses', [ControladorContabilidad::class, 'gasto']);
    Route::post('/api/expenses/{gasto}/void', [ControladorContabilidad::class, 'anularGasto']);
    Route::post('/api/funds/opening', [ControladorContabilidad::class, 'aperturaFondo']);
    Route::get('/api/rates/{date}', [ControladorContabilidad::class, 'tasa'])->middleware('throttle:20,1');
    Route::post('/api/rates', [ControladorContabilidad::class, 'guardarTasa']);
    Route::put('/api/settings', [ControladorContabilidad::class, 'configuracion']);
    Route::get('/documents/charges/{cargo}', [ControladorDocumentos::class, 'cargo'])->name('documents.charge');
    Route::get('/documents/payments/{pago}', [ControladorDocumentos::class, 'pago'])->name('documents.payment');
    Route::get('/documents/properties/{inmueble}', [ControladorDocumentos::class, 'estadoCuenta'])->name('documents.statement');
    Route::get('/documents/properties/{inmueble}/solvency', [ControladorDocumentos::class, 'solvencia'])->name('documents.solvency');
    Route::post('/api/communications', [ControladorComunicaciones::class, 'guardar']);
    Route::get('/api/deliveries/{envio}/preview', [ControladorComunicaciones::class, 'vistaPrevia']);
    Route::post('/api/deliveries/{envio}/retry', [ControladorComunicaciones::class, 'reintentar']);

    Route::middleware('permission:configuracion.gestionar')->group(function (): void {
        Route::get('/gmail/connect', [ControladorGmail::class, 'redirigir'])->name('gmail.redirect');
        Route::get('/gmail/callback', [ControladorGmail::class, 'completarAutorizacion'])->name('gmail.callback');
        Route::put('/api/gmail/credentials', [ControladorGmail::class, 'guardarCredenciales'])->middleware('throttle:10,1')->name('gmail.credentials');
        Route::delete('/api/gmail', [ControladorGmail::class, 'desconectar'])->name('gmail.disconnect');
        Route::post('/api/gmail/test', [ControladorGmail::class, 'probar'])->middleware('throttle:10,1')->name('gmail.test');
    });
});
