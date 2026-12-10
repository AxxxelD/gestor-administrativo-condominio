<?php

namespace App\Http\Controllers;

use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Persona;
use App\Models\RegistroAuditoria;
use App\Services\Dinero;
use App\Services\ServicioFinanciero;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ControladorComunidad extends Controller
{
    public function inmueble(Request $request, ?Inmueble $inmueble = null): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('comunidad.gestionar'), 403);
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:30', Rule::unique('inmuebles')->ignore($inmueble?->id)],
            'estado_ocupacion' => ['required', Rule::in(['occupied', 'rented', 'vacant'])],
            'activo' => ['required', 'boolean'],
        ]);
        $inmueble ??= new Inmueble;
        $inmueble->fill($datos)->save();
        RegistroAuditoria::record('save', $inmueble, $datos);

        return response()->json($inmueble);
    }

    public function persona(Request $request, ?Persona $persona = null): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('comunidad.gestionar'), 403);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'numero_identidad' => ['required', 'string', 'max:40', Rule::unique('personas')->ignore($persona?->id)],
            'email' => ['nullable', 'email', 'max:200'],
            'telefono' => ['nullable', 'string', 'max:40'],
        ]);
        $persona ??= new Persona;
        $persona->fill($datos)->save();
        RegistroAuditoria::record('save', $persona);

        return response()->json($persona);
    }

    public function ocupacion(Request $request, ?Ocupacion $ocupacion = null): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('comunidad.gestionar'), 403);
        $datos = $request->validate([
            'inmueble_id' => ['required', 'exists:inmuebles,id'],
            'persona_id' => ['required', 'exists:personas,id'],
            'responsable_pago' => ['sometimes', 'boolean'],
            'vinculo' => ['required', Rule::in(['owner', 'tenant', 'resident'])],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio'],
        ]);
        $ocupacion ??= new Ocupacion;
        if ($datos['vinculo'] !== 'tenant') {
            $datos['responsable_pago'] = false;
        }
        $ocupacion->fill($datos)->save();
        RegistroAuditoria::record('save', $ocupacion, $datos);

        return response()->json($ocupacion);
    }

    public function saldoInicial(Request $request, Inmueble $inmueble, ServicioFinanciero $finanzas): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('finanzas.gestionar'), 403);
        $datos = $request->validate([
            'amount_usd' => ['required', 'numeric', 'between:-10000000,10000000', 'regex:/^-?\d+(\.\d{1,2})?$/'],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        DB::transaction(function () use ($finanzas, $inmueble, $datos, $request): void {
            $finanzas->establecerSaldoInicial($inmueble, Dinero::parse((string) $datos['amount_usd']), $datos['fecha'], $request->user()->id);
            RegistroAuditoria::record('opening', $inmueble, $datos);
        });

        return response()->json(['message' => 'Saldo inicial registrado.']);
    }

    public function estadoCuenta(Request $request, Inmueble $inmueble, ServicioFinanciero $finanzas): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('finanzas.consultar') && $request->user()->puedeAccederAlInmueble($inmueble->id), 403);
        $statement = $finanzas->estadoDeCuenta($inmueble);
        if (! $request->user()->tieneAccesoGlobalAInmuebles()) {
            foreach ($statement['credits'] as $credito) {
                $credito->unsetRelation('payment');
            }
        }

        return response()->json($statement);
    }
}
