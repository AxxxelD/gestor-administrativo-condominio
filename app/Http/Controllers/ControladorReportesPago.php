<?php

namespace App\Http\Controllers;

use App\Models\CuentaBancaria;
use App\Models\Inmueble;
use App\Models\Pago;
use App\Models\RegistroAuditoria;
use App\Models\ReportePago;
use App\Models\Usuario;
use App\Services\Dinero;
use App\Services\ServicioFinanciero;
use App\Services\ServicioReportesPago;
use App\Services\ServicioTasasCambio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ControladorReportesPago extends Controller
{
    public function guardar(Request $request, ServicioTasasCambio $tasas): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->rol === 'resident', 403);
        $datos = $request->validate([
            'inmueble_id' => ['required', 'integer'],
            'cuenta_bancaria_id' => ['required', 'integer', Rule::exists('cuentas_bancarias', 'id')->where('activo', true)],
            'fecha_pago' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.ReportePago::EARLIEST_PAID_ON, 'before_or_equal:today'],
            'referencia' => ['required', 'string', 'max:100'],
            'amount_bs' => ['required', 'numeric', 'gt:0', 'max:1000000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'proof' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);
        abort_unless($usuario->puedeAccederAlInmueble((int) $datos['inmueble_id']), 403);
        $inmueble = Inmueble::findOrFail($datos['inmueble_id']);
        if (! $inmueble->activo || $inmueble->fecha_apertura?->toDateString() > $datos['fecha_pago']) {
            throw ValidationException::withMessages(['inmueble_id' => 'Elige un TH activo a la fecha de la transferencia.']);
        }
        $rate = $tasas->lookup($datos['fecha_pago']);
        $importeBs = Dinero::parse((string) $datos['amount_bs']);
        $importeUsd = Dinero::bolivaresADolares($importeBs, $rate->tasa_millonesimas);
        if ($importeUsd < 1 || $importeUsd > ServicioFinanciero::MAX_AMOUNT) {
            throw ValidationException::withMessages(['amount_bs' => 'El equivalente en dólares está fuera del rango admitido.']);
        }
        $path = $request->file('proof')->store('payment-proofs', 'local');
        abort_unless($path, 503, 'No se pudo guardar el comprobante. Intenta nuevamente.');
        try {
            $reporte = DB::transaction(function () use ($usuario, $datos, $rate, $importeBs, $importeUsd, $path): ReportePago {
                $cuenta = CuentaBancaria::lockForUpdate()->findOrFail($datos['cuenta_bancaria_id']);
                if (! $cuenta->activo || $cuenta->fecha_apertura?->toDateString() > $datos['fecha_pago']) {
                    throw ValidationException::withMessages(['cuenta_bancaria_id' => 'La cuenta debe estar activa a la fecha del pago.']);
                }
                $referencia = ['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => $datos['fecha_pago'], 'referencia' => $datos['referencia']];
                if (Pago::where($referencia)->where('estado', 'posted')->exists()
                    || ReportePago::where($referencia)->where('reportado_por', $usuario->id)->where('estado', 'pending')->exists()) {
                    throw ValidationException::withMessages(['referencia' => 'Esta transferencia ya está registrada o en revisión.']);
                }
                $reporte = ReportePago::create($referencia + [
                    'reportado_por' => $usuario->id, 'inmueble_id' => $datos['inmueble_id'], 'ruta_comprobante' => $path,
                    'importe_centimos_bs' => $importeBs, 'importe_centavos_usd' => $importeUsd, 'tasa_millonesimas' => $rate->tasa_millonesimas,
                    'fuente_tasa' => $rate->fuente, 'fecha_referencia_tasa' => $rate->fecha_referencia,
                ]);
                RegistroAuditoria::record('submit_payment', $reporte);

                return $reporte;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json($reporte, 201);
    }

    public function revisar(Request $request, ReportePago $reporte, ServicioFinanciero $finanzas, ServicioReportesPago $reportes): JsonResponse
    {
        $responsable = $request->user();
        abort_unless($responsable->tienePermiso('pagos.gestionar') && $responsable->puedeAccederAlInmueble($reporte->inmueble_id), 403);
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['approved', 'rejected'])],
            'motivo' => ['exclude_unless:estado,rejected', 'required', 'string', 'min:3', 'max:500'],
        ]);
        DB::transaction(function () use ($datos, $reporte, $finanzas, $responsable, $reportes): void {
            $locked = ReportePago::lockForUpdate()->findOrFail($reporte->id);
            abort_unless($locked->estado === 'pending', 409, 'Este reporte ya fue revisado. Actualiza la lista de pagos.');
            $residente = Usuario::findOrFail($locked->reportado_por);
            $credito = null;
            if ($datos['estado'] === 'approved') {
                $pago = $finanzas->registrarPago($locked->only(['cuenta_bancaria_id', 'fecha_pago', 'referencia', 'importe_centimos_bs', 'tasa_millonesimas', 'fuente_tasa', 'fecha_referencia_tasa']) + [
                    'clave_idempotencia' => 'resident-submission-'.$locked->id,
                    'splits' => [['inmueble_id' => $locked->inmueble_id, 'importe_centavos_usd' => $locked->importe_centavos_usd]],
                ], $responsable->id);
                $locked->pago_id = $pago->id;
                $credito = $pago->credits->sole();
            }
            $reviewedAt = now();
            $locked->fill($datos + ['revisado_por' => $responsable->id, 'fecha_revision' => $reviewedAt,
                'vencimiento_comprobante' => $reviewedAt->copy()->addMonthsNoOverflow(3)])->save();
            RegistroAuditoria::record('review_payment', $locked, $datos);
            if ($credito) {
                $reportes->receipt($residente->email, $credito, $responsable->id);
            } else {
                $reportes->send($residente->email, 'Pago rechazado · '.$locked->referencia, 'La administración revisó tu transferencia del '.$locked->fecha_pago.'. Motivo del rechazo: '.$locked->motivo, $responsable->id);
            }
        }, 3);

        return response()->json(['message' => $datos['estado'] === 'approved' ? 'Pago aprobado. El abono y el recibo están disponibles para el residente.' : 'Pago rechazado. El residente puede consultar el motivo.']);
    }

    public function comprobante(Request $request, ReportePago $reporte): BinaryFileResponse
    {
        $usuario = $request->user();
        $ownsReport = $usuario->rol === 'resident' && $usuario->id === $reporte->reportado_por;
        abort_unless(($ownsReport || $usuario->tienePermiso('pagos.gestionar')) && $usuario->puedeAccederAlInmueble($reporte->inmueble_id), 403);
        abort_unless($reporte->proof_available, 410, 'Venció el plazo de conservación de la captura.');
        $disk = Storage::disk('local');
        abort_unless($disk->exists($reporte->ruta_comprobante), 404);

        return response()->file($disk->path($reporte->ruta_comprobante), ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'])->setPrivate();
    }
}
