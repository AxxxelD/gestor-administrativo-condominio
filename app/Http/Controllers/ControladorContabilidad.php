<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\Gasto;
use App\Models\Ocupacion;
use App\Models\Pago;
use App\Models\PartidaPeriodo;
use App\Models\PeriodoFinanciero;
use App\Models\Persona;
use App\Models\PlantillaGasto;
use App\Models\RegistroAuditoria;
use App\Models\TasaCambio;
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

class ControladorContabilidad extends Controller
{
    private const CATEGORIES = ['sector_fixed', 'sector_variable', 'common_fixed', 'common_variable'];

    public function periodo(Request $request): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        $datos = $request->validate(['mes' => ['required', 'date_format:Y-m', 'unique:periodos_financieros,mes'], 'reserva_puntos_basicos' => ['required', 'integer', 'between:0,10000']]);
        $periodo = PeriodoFinanciero::create($datos + ['estado' => 'draft']);
        RegistroAuditoria::record('create', $periodo, $datos);

        return response()->json($periodo, 201);
    }

    public function cargarHabituales(Request $request, PeriodoFinanciero $periodo): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        DB::transaction(function () use ($periodo): void {
            $this->draft($periodo);
            foreach (PlantillaGasto::where('activo', true)->where('recurrente', true)->get() as $plantilla) {
                PartidaPeriodo::firstOrCreate(['periodo_financiero_id' => $periodo->id, 'plantilla_gasto_id' => $plantilla->id], $plantilla->only(['descripcion', 'categoria', 'importe_centavos_usd', 'es_provision']));
            }
            RegistroAuditoria::record('load_recurring', $periodo);
        });

        return response()->json(['message' => 'Conceptos habituales cargados.']);
    }

    public function partida(Request $request, PeriodoFinanciero $periodo): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        $datos = $this->datosPartida($request);
        $item = DB::transaction(function () use ($periodo, $datos): PartidaPeriodo {
            $this->draft($periodo);
            $item = PartidaPeriodo::create($datos + ['periodo_financiero_id' => $periodo->id]);
            RegistroAuditoria::record('create', $item, $datos);

            return $item;
        });

        return response()->json($item, 201);
    }

    public function actualizarPartida(Request $request, PartidaPeriodo $item): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        $datos = $this->datosPartida($request);
        DB::transaction(function () use ($item, $datos): void {
            $this->draft(PeriodoFinanciero::findOrFail($item->periodo_financiero_id));
            $item->update($datos);
            RegistroAuditoria::record('update', $item, $datos);
        });

        return response()->json($item);
    }

    public function eliminarPartida(Request $request, PartidaPeriodo $item): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        DB::transaction(function () use ($item): void {
            $this->draft(PeriodoFinanciero::findOrFail($item->periodo_financiero_id));
            RegistroAuditoria::record('delete', $item, $item->only(['descripcion', 'importe_centavos_usd']));
            $item->delete();
        });

        return response()->json(['message' => 'Concepto retirado del borrador.']);
    }

    public function adjuntar(Request $request, PartidaPeriodo $item): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        $request->validate(['attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);
        $file = $request->file('attachment');
        $path = $file->store('receipts', 'local');
        try {
            DB::transaction(function () use ($item, $path, $file): void {
                $this->draft(PeriodoFinanciero::findOrFail($item->periodo_financiero_id));
                $item->update(['ruta_adjunto' => $path, 'nombre_adjunto' => $file->getClientOriginalName()]);
                RegistroAuditoria::record('attach', $item);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json($item);
    }

    public function descargarAdjunto(Request $request, PartidaPeriodo $item): BinaryFileResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        abort_unless($item->ruta_adjunto && Storage::disk('local')->exists($item->ruta_adjunto), 404);

        return response()->download(Storage::disk('local')->path($item->ruta_adjunto), $item->nombre_adjunto);
    }

    public function emitir(Request $request, PeriodoFinanciero $periodo, ServicioFinanciero $finanzas): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');

        return response()->json(DB::transaction(function () use ($finanzas, $periodo, $request): PeriodoFinanciero {
            $result = $finanzas->emitirPeriodo($periodo, $request->user()->id);
            RegistroAuditoria::record('issue', $result);
            $issuedSettings = Configuracion::firstOrCreate(['clave_configuracion' => 'period_document_'.$periodo->id], ['valor' => Configuracion::values()])->valor;
            foreach ($result->charges()->with('property')->get() as $cargo) {
                if ($cargo->copia_documento !== null) {
                    continue;
                }
                $propietarios = Ocupacion::where('inmueble_id', $cargo->inmueble_id)->where('vinculo', 'owner')->whereDate('fecha_inicio', '<=', today())->where(fn ($query) => $query->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', today()))->pluck('persona_id');
                $state = $finanzas->estadoDeCuenta($cargo->property);
                $cargo->forceFill(['copia_documento' => [
                    'codigo' => $cargo->property->codigo,
                    'owners' => Persona::whereIn('id', $propietarios)->pluck('nombre')->join(', '),
                    'balance_usd_cents' => $state['balance_usd_cents'],
                    'settings' => $issuedSettings,
                ]])->save();
            }

            return $result;
        }));
    }

    public function plantilla(Request $request, ?PlantillaGasto $plantilla = null): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        $datos = $this->datosPartida($request);
        unset($datos['fecha_servicio']);
        $datos += $request->validate(['recurrente' => ['required', 'boolean'], 'activo' => ['required', 'boolean']]);
        $plantilla ??= new PlantillaGasto;
        $plantilla->fill($datos)->save();
        RegistroAuditoria::record('save', $plantilla, $datos);

        return response()->json($plantilla);
    }

    public function cuentaBancaria(Request $request): JsonResponse
    {
        $this->permit($request, 'tesoreria.gestionar');
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:150'], 'opening_balance_bs' => ['required', 'numeric', 'between:0,1000000000', 'regex:/^\d+(\.\d{1,2})?$/']]);
        $cuenta = CuentaBancaria::create(['nombre' => $datos['nombre'], 'saldo_inicial_centimos_bs' => Dinero::parse((string) $datos['opening_balance_bs']), 'activo' => true]);
        RegistroAuditoria::record('create', $cuenta);

        return response()->json($cuenta, 201);
    }

    public function pago(Request $request, ServicioFinanciero $finanzas, ServicioReportesPago $reportes): JsonResponse
    {
        $this->permit($request, 'pagos.gestionar');
        $datos = $this->datosTransferencia($request);
        $splitData = $request->validate(['referencia' => ['required', 'string', 'max:100'], 'splits' => ['required', 'array', 'min:1'], 'splits.*.inmueble_id' => ['required', 'integer', 'distinct', 'exists:inmuebles,id'], 'splits.*.amount_usd' => ['required', 'numeric', 'gt:0', 'max:10000000', 'regex:/^\d+(\.\d{1,2})?$/']]);
        $datos['referencia'] = $splitData['referencia'];
        $datos['splits'] = [];
        foreach ($splitData['splits'] as $split) {
            abort_unless($request->user()->puedeAccederAlInmueble((int) $split['inmueble_id']), 403);
            $datos['splits'][] = ['inmueble_id' => (int) $split['inmueble_id'], 'importe_centavos_usd' => Dinero::parse((string) $split['amount_usd'])];
        }
        $pago = DB::transaction(function () use ($finanzas, $datos, $request, $reportes): Pago {
            $pago = $finanzas->registrarPago($datos, $request->user()->id);
            if ($pago->wasRecentlyCreated) {
                $reportes->notificarInmuebles($pago, $request->user()->id);
            }
            RegistroAuditoria::record('payment', $pago, ['rate_date' => $request->input('fecha_pago'), 'fuente_tasa' => $request->input('fuente_tasa', 'Registro autorizado')]);

            return $pago;
        });

        return response()->json($pago, 201);
    }

    public function anularPago(Request $request, Pago $pago, ServicioFinanciero $finanzas): JsonResponse
    {
        $this->permit($request, 'pagos.gestionar');
        $this->permit($request, 'finanzas.gestionar');
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']]);
        $result = $finanzas->anularPago($pago, $datos['motivo'], $request->user()->id);
        RegistroAuditoria::record('void', $result, $datos);

        return response()->json($result);
    }

    public function gasto(Request $request, ServicioFinanciero $finanzas): JsonResponse
    {
        $this->permit($request, 'tesoreria.gestionar');
        $datos = $this->datosTransferencia($request) + $request->validate(['descripcion' => ['required', 'string', 'max:255'], 'referencia' => ['nullable', 'string', 'max:100'], 'fondo' => ['required', Rule::in(['operating', 'reserve', 'provision'])], 'partida_periodo_id' => ['nullable', 'exists:partidas_periodo,id']]);
        $gasto = $finanzas->registrarGasto($datos, $request->user()->id);
        RegistroAuditoria::record('expense', $gasto);

        return response()->json($gasto, 201);
    }

    public function anularGasto(Request $request, Gasto $gasto, ServicioFinanciero $finanzas): JsonResponse
    {
        $this->permit($request, 'tesoreria.gestionar');
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']]);
        $result = $finanzas->anularGasto($gasto, $datos['motivo'], $request->user()->id);
        RegistroAuditoria::record('void', $result, $datos);

        return response()->json($result);
    }

    public function aperturaFondo(Request $request, ServicioFinanciero $finanzas): JsonResponse
    {
        $this->permit($request, 'tesoreria.gestionar');
        $datos = $request->validate(['fondo' => ['required', Rule::in(['reserve', 'provision'])], 'amount_usd' => ['required', 'numeric', 'between:0,10000000', 'regex:/^\d+(\.\d{1,2})?$/'], 'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);
        $opening = $finanzas->establecerAperturaFondo($datos['fondo'], Dinero::parse((string) $datos['amount_usd']), $datos['fecha'], $request->user()->id);
        RegistroAuditoria::record('opening', $opening);

        return response()->json($opening);
    }

    public function tasa(Request $request, string $date, ServicioTasasCambio $tasas): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->rol === 'resident' || $usuario->tienePermiso('finanzas.consultar') || $usuario->tienePermiso('pagos.gestionar') || $usuario->tienePermiso('tesoreria.gestionar'), 403);
        validator(['fecha' => $date], ['fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']])->validate();

        return response()->json($tasas->lookup($date)->only(['fecha', 'tasa_millonesimas', 'fuente', 'fecha_referencia']));
    }

    public function guardarTasa(Request $request): JsonResponse
    {
        $this->permit($request, 'finanzas.gestionar');
        $datos = $request->validate(['fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'rate' => ['required', 'numeric', 'gt:0', 'max:1000000', 'regex:/^\d+(\.\d{1,6})?$/'], 'motivo' => ['required', 'string', 'min:5', 'max:255']]);
        $anterior = TasaCambio::where('fecha', $datos['fecha'])->first()?->toArray();
        $rate = TasaCambio::updateOrCreate(['fecha' => $datos['fecha']], ['tasa_millonesimas' => Dinero::rate((string) $datos['rate']), 'fecha_referencia' => $datos['fecha'], 'fuente' => 'Manual', 'motivo' => $datos['motivo'], 'creado_por' => $request->user()->id]);
        RegistroAuditoria::record('rate', $rate, ['previous' => $anterior, 'motivo' => $datos['motivo']]);

        return response()->json($rate);
    }

    public function configuracion(Request $request): JsonResponse
    {
        $this->permit($request, 'configuracion.gestionar');
        $datos = $request->validate([
            'condominium_name' => ['required', 'string', 'max:150'],
            'rif' => ['nullable', 'string', 'max:30'],
            'units_count' => ['sometimes', 'integer', 'between:1,1000000'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'bank_instructions' => ['nullable', 'string', 'max:1500'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'demo' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($datos): void {
            foreach ($datos as $key => $value) {
                $stored = match ($key) {
                    'units_count' => (int) $value,
                    'demo' => (bool) $value,
                    default => $value ?? '',
                };
                $setting = Configuracion::updateOrCreate(['clave_configuracion' => $key], ['valor' => $stored]);
                RegistroAuditoria::record('settings', $setting, ['clave_configuracion' => $key]);
            }
        });

        return response()->json(Configuracion::values());
    }

    private function permit(Request $request, string $permiso): void
    {
        abort_unless($request->user()->tienePermiso($permiso), 403, 'Tu cuenta no tiene permiso para esta operación.');
    }

    private function draft(PeriodoFinanciero $periodo): void
    {
        $locked = PeriodoFinanciero::whereKey($periodo->id)->lockForUpdate()->firstOrFail();
        if ($locked->estado !== 'draft') {
            throw ValidationException::withMessages(['period' => 'El período ya fue emitido y conserva sus importes históricos.']);
        }
    }

    private function datosPartida(Request $request): array
    {
        $datos = $request->validate(['descripcion' => ['required', 'string', 'max:255'], 'categoria' => ['required', Rule::in(self::CATEGORIES)], 'amount_usd' => ['required', 'numeric', 'between:-10000000,10000000', 'regex:/^-?\d+(\.\d{1,2})?$/'], 'es_provision' => ['required', 'boolean'], 'fecha_servicio' => ['nullable', 'date_format:Y-m-d']]);
        $datos['importe_centavos_usd'] = Dinero::parse((string) $datos['amount_usd']);
        unset($datos['amount_usd']);

        return $datos;
    }

    private function datosTransferencia(Request $request): array
    {
        $datos = $request->validate(['cuenta_bancaria_id' => ['required', 'exists:cuentas_bancarias,id'], 'fecha_pago' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'amount_bs' => ['required', 'numeric', 'gt:0', 'max:1000000000', 'regex:/^\d+(\.\d{1,2})?$/'], 'rate' => ['required', 'numeric', 'gt:0', 'max:1000000', 'regex:/^\d+(\.\d{1,6})?$/'], 'clave_idempotencia' => ['required', 'uuid']]);
        $datos['importe_centimos_bs'] = Dinero::parse((string) $datos['amount_bs']);
        $datos['tasa_millonesimas'] = Dinero::rate((string) $datos['rate']);
        $saved = TasaCambio::where('fecha', $datos['fecha_pago'])->first();
        if ((! $saved || $saved->tasa_millonesimas !== $datos['tasa_millonesimas']) && ! $request->user()->tienePermiso('finanzas.gestionar')) {
            throw ValidationException::withMessages(['rate' => 'Selecciona la tasa registrada para esa fecha o solicita que la administradora la registre.']);
        }
        $usesSaved = $saved && $saved->tasa_millonesimas === $datos['tasa_millonesimas'];
        $datos['fuente_tasa'] = $usesSaved ? $saved->fuente : 'Manual al registrar';
        $datos['fecha_referencia_tasa'] = $usesSaved ? $saved->fecha_referencia : $datos['fecha_pago'];
        unset($datos['amount_bs'], $datos['rate']);

        return $datos;
    }
}
