<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\Configuracion;
use App\Models\CreditoInmueble;
use App\Models\CuentaBancaria;
use App\Models\Inmueble;
use App\Models\ReportePago;
use App\Services\ServicioFinanciero;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ControladorResidentes extends Controller
{
    public function __invoke(Request $request, ServicioFinanciero $finanzas): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->rol === 'resident', 403);
        $ids = $usuario->ids_inmuebles ?? [];
        $models = Inmueble::whereIn('id', $ids)->orderBy('codigo')->get();
        Inmueble::asignarNombresResponsables($models);
        $inmuebles = $models->map(function (Inmueble $inmueble) use ($finanzas): array {
            $state = $finanzas->estadoDeCuenta($inmueble);
            $state['charges']->load('period:id,month,status');

            return $inmueble->only(['id', 'codigo', 'activo']) + [
                'responsible_name' => $inmueble->getAttribute('responsible_name'),
            ] + Arr::only($state, ['debt_usd_cents', 'credit_usd_cents']) + [
                'statement_url' => route('documents.statement', $inmueble, false),
                'charges' => $state['charges']->map(fn (Cargo $cargo): array => $cargo->only(['id', 'descripcion', 'fecha_cargo', 'outstanding_usd_cents', 'paid_usd_cents']) + [
                    'mes' => $cargo->period?->mes,
                    'importe_centavos_usd' => $cargo->capital_centavos_usd + $cargo->reserva_centavos_usd,
                    'document_url' => $cargo->period?->estado === 'issued' ? route('documents.charge', $cargo, false) : null,
                ])->reverse()->values(),
                'credits' => $state['credits']->map(fn (CreditoInmueble $credito): array => $credito->only(['id', 'importe_centavos_usd', 'fecha_abono']) + [
                    'referencia' => $credito->payment?->referencia,
                    'tasa_millonesimas' => $credito->payment?->tasa_millonesimas,
                    'receipt_url' => $credito->pago_id ? route('documents.receipt', $credito, false) : null,
                ])->reverse()->values(),
            ];
        });

        return response()->json([
            'properties' => $inmuebles,
            'earliest_paid_on' => ReportePago::EARLIEST_PAID_ON,
            'banks' => CuentaBancaria::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'settings' => Configuracion::visiblePara($usuario),
            'submissions' => ReportePago::where('reportado_por', $usuario->id)->whereIn('inmueble_id', $ids)->with('payment:id,estado')->latest('id')->get(),
        ]);
    }
}
