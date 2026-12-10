<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\Configuracion;
use App\Models\CreditoInmueble;
use App\Models\Inmueble;
use App\Models\Pago;
use App\Services\ServicioFinanciero;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ControladorDocumentos extends Controller
{
    public function cargo(Request $request, Cargo $cargo): Response
    {
        $usuario = $request->user();
        $published = $usuario->rol === 'resident' && $cargo->period?->estado === 'issued';
        abort_unless(($published || $usuario->tienePermiso('finanzas.consultar')) && $usuario->puedeAccederAlInmueble($cargo->inmueble_id), 403);

        return Pdf::loadView('documentos.aviso', self::datosDelCargo($cargo))->setPaper('a4')->download('aviso-'.$cargo->id.'.pdf');
    }

    public static function datosDelCargo(Cargo $cargo): array
    {
        $cargo->load(['property', 'period']);
        $snapshot = $cargo->copia_documento ?? [];

        return [
            'charge' => $cargo,
            'period' => $cargo->period,
            'items' => \App\Services\VocabularioApi::cambiarClaves($cargo->period?->copia_partidas ?? [], \App\Services\VocabularioApi::COLUMNAS),
            'settings' => Configuracion::values(),
            'codigo' => $snapshot['codigo'] ?? $snapshot['code'] ?? $cargo->property->codigo,
            'owners' => $snapshot['owners'] ?? '',
            'balance' => $snapshot['balance_usd_cents'] ?? null,
        ];
    }

    public function pago(Request $request, Pago $pago): Response
    {
        abort_unless($request->user()->tienePermiso('pagos.consultar'), 403);
        $pago->load('credits.property');
        foreach ($pago->credits as $credito) {
            abort_unless($request->user()->puedeAccederAlInmueble($credito->inmueble_id), 403);
        }

        return Pdf::loadView('documentos.pago', ['payment' => $pago, 'settings' => Configuracion::values()])->setPaper('a4')->download('pago-'.$pago->id.'.pdf');
    }

    public function estadoCuenta(Request $request, Inmueble $inmueble, ServicioFinanciero $finanzas): Response
    {
        $usuario = $request->user();
        abort_unless(($usuario->rol === 'resident' || $usuario->tienePermiso('finanzas.consultar')) && $usuario->puedeAccederAlInmueble($inmueble->id), 403);
        $state = $finanzas->estadoDeCuenta($inmueble);

        return Pdf::loadView('documentos.estado_cuenta', ['state' => $state, 'property' => $inmueble, 'settings' => Configuracion::values()])->setPaper('a4')->download('estado-'.$inmueble->codigo.'.pdf');
    }

    public function solvencia(Request $request, Inmueble $inmueble, ServicioFinanciero $finanzas): Response
    {
        $usuario = $request->user();
        abort_unless(in_array($usuario->rol, ['superuser', 'admin'], true) && $usuario->puedeAccederAlInmueble($inmueble->id), 403);
        $state = $finanzas->estadoDeCuenta($inmueble);
        abort_unless($state['debt_usd_cents'] === 0, 409, 'Este TH tiene deuda pendiente. Actualiza su estado de cuenta.');

        return Pdf::loadView('documentos.solvencia', [
            'property' => $inmueble, 'settings' => Configuracion::values(), 'issuer' => $usuario->nombre, 'issuedAt' => now(),
        ])->setPaper('a4')->download('solvencia-'.$inmueble->codigo.'.pdf')->setPrivate()->setMaxAge(0);
    }

    public function recibo(Request $request, CreditoInmueble $credito): Response
    {
        $usuario = $request->user();
        abort_unless(($usuario->rol === 'resident' || $usuario->tienePermiso('pagos.consultar')) && $usuario->puedeAccederAlInmueble($credito->inmueble_id), 403);
        abort_unless($credito->pago_id, 404);

        return Pdf::loadView('documentos.recibo', ['credit' => $credito->load('property', 'payment'), 'settings' => Configuracion::values()])->setPaper('a4')->download('recibo-'.$credito->id.'.pdf');
    }
}
