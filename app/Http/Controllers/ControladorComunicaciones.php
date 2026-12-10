<?php

namespace App\Http\Controllers;

use App\Jobs\SendCondominiumEmail;
use App\Models\Cargo;
use App\Models\Envio;
use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Persona;
use App\Models\RegistroAuditoria;
use App\Models\Usuario;
use App\Services\ServicioGmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ControladorComunicaciones extends Controller
{
    public function __construct(private ServicioGmail $gmail) {}

    public function guardar(Request $request): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('comunicaciones.gestionar'), 403);
        $datos = $request->validate([
            'asunto' => ['required', 'string', 'max:200'],
            'cuerpo' => ['required', 'string', 'max:10000'],
            'clase' => ['required', Rule::in(['announcement', 'notice'])],
            'ids_inmuebles' => ['present', 'array'],
            'ids_inmuebles.*' => ['integer', 'exists:inmuebles,id'],
            'period_id' => ['required_if:clase,notice', 'nullable', 'exists:periodos_financieros,id'],
        ]);
        $ids = $datos['ids_inmuebles'];
        if ($ids === []) {
            $ids = $request->user()->tieneAccesoGlobalAInmuebles() ? Inmueble::where('activo', true)->pluck('id')->all() : $request->user()->ids_inmuebles;
        }
        foreach ($ids as $id) {
            abort_unless($request->user()->puedeAccederAlInmueble((int) $id), 403);
        }
        $preview = $this->isPreview();
        $deliveries = DB::transaction(function () use ($datos, $ids, $request, $preview): array {
            $created = [];
            $seen = [];
            foreach ($ids as $id) {
                $cargo = null;
                if ($datos['clase'] === 'notice') {
                    $cargo = Cargo::where('inmueble_id', $id)->where('periodo_financiero_id', $datos['period_id'])->first();
                    if (! $cargo) {
                        continue;
                    }
                }
                $ocupantes = Ocupacion::where('inmueble_id', $id)
                    ->whereIn('vinculo', ['owner', 'tenant'])
                    ->whereDate('fecha_inicio', '<=', today())
                    ->where(fn ($query) => $query->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', today()))
                    ->get();

                $contacts = $cargo ? Inmueble::contactosDePago($ocupantes) : $ocupantes;
                $emails = Persona::whereIn('id', $contacts->pluck('persona_id'))->whereNotNull('email')->pluck('email');
                if (! $cargo) {
                    $emails = $emails->merge(
                        Usuario::where('rol', 'resident')
                            ->where('activo', true)
                            ->where('activacion_pendiente', false)
                            ->whereNotNull('email')
                            ->whereJsonContains('ids_inmuebles', (int) $id)
                            ->pluck('email')
                    );
                }

                foreach ($emails as $rawEmail) {
                    $email = trim((string) $rawEmail);
                    if ($email === '') {
                        continue;
                    }
                    $key = strtolower($email).'|'.($cargo?->id ?? 'general');
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $envio = Envio::create([
                        'destinatario' => $email,
                        'asunto' => $datos['asunto'],
                        'cuerpo' => $datos['cuerpo'],
                        'clase' => $datos['clase'],
                        'cargo_id' => $cargo?->id,
                        'estado' => $preview ? 'preview' : 'queued',
                        'creado_por' => $request->user()->id,
                    ]);
                    RegistroAuditoria::record('email_prepare', $envio);
                    if (! $preview) {
                        SendCondominiumEmail::dispatch($envio->id)->afterCommit();
                    }
                    $created[] = $envio;
                }
            }

            return $created;
        });

        return response()->json([
            'deliveries' => $deliveries,
            'message' => count($deliveries).' correos preparados'.($preview ? ' en vista previa. Conecta la cuenta de Gmail del condominio para entregarlos.' : ' para envío.'),
        ]);
    }

    public function vistaPrevia(Request $request, Envio $envio): View
    {
        abort_unless($request->user()->tienePermiso('comunicaciones.gestionar') && ($request->user()->tieneAccesoGlobalAInmuebles() || $envio->creado_por === $request->user()->id), 403);

        return view('correos.envio', ['delivery' => $envio]);
    }

    public function reintentar(Request $request, Envio $envio): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('comunicaciones.gestionar') && ($request->user()->tieneAccesoGlobalAInmuebles() || $envio->creado_por === $request->user()->id), 403);
        abort_if($this->isPreview(), 422, 'Conecta la cuenta de Gmail o configura el servicio de correo antes de enviar.');
        DB::transaction(function () use ($envio): void {
            $locked = Envio::whereKey($envio->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->estado, ['preview', 'failed'], true), 422, 'El correo ya fue enviado o está en proceso.');
            $locked->update(['estado' => 'queued', 'error' => null]);
            SendCondominiumEmail::dispatch($locked->id)->afterCommit();
        });

        return response()->json(['message' => 'Correo puesto en cola.']);
    }

    private function isPreview(): bool
    {
        return $this->gmail->usaVistaPrevia();
    }
}
