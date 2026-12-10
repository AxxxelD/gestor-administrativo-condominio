<?php

namespace App\Http\Controllers;

use App\Models\Inmueble;
use App\Models\RegistroAuditoria;
use App\Models\Usuario;
use App\Services\ServicioInvitaciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ControladorUsuarios extends Controller
{
    public function listar(Request $request): JsonResponse
    {
        $responsable = $request->user();
        $inmuebles = Inmueble::query()->orderBy('codigo');

        if (! $responsable->tieneAccesoGlobalAInmuebles()) {
            $inmuebles->whereIn('id', $responsable->ids_inmuebles ?? []);
        }

        return response()->json([
            'users' => Usuario::query()->orderBy('nombre')->get()
                ->filter(fn (Usuario $usuario): bool => $this->puedeAdministrar($responsable, $usuario))->values(),
            'permisos' => array_values(array_intersect(Usuario::PERMISOS, $responsable->capabilities())),
            'properties' => $inmuebles->get(['id', 'codigo']),
        ]);
    }

    public function guardar(Request $request, ServicioInvitaciones $invitaciones): JsonResponse
    {
        $datos = $this->validated($request);
        $result = DB::transaction(function () use ($request, $datos, $invitaciones): array {
            $responsable = Usuario::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($responsable->tienePermiso('usuarios.gestionar'), 403);
            $this->autorizarAsignacionAcceso($responsable, $datos);
            $usuario = new Usuario($datos);
            $usuario->forceFill(['password' => Str::random(64), 'activacion_pendiente' => true])->save();
            RegistroAuditoria::record('create', $usuario, $usuario->only(['rol', 'activo', 'permisos', 'ids_inmuebles']));

            return ['user' => $usuario] + $invitaciones->invite($usuario);
        });

        return response()->json($result, 201)->header('Cache-Control', 'no-store');
    }

    public function volverAInvitar(Request $request, Usuario $usuario, ServicioInvitaciones $invitaciones): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $usuario, $invitaciones): array {
            $responsable = Usuario::lockForUpdate()->findOrFail($request->user()->id);
            $target = Usuario::lockForUpdate()->findOrFail($usuario->id);
            abort_unless($responsable->tienePermiso('usuarios.gestionar') && $this->puedeAdministrar($responsable, $target), 403);
            abort_unless($target->activacion_pendiente && $target->activo, 409, 'La cuenta debe estar habilitada y pendiente de activación.');
            RegistroAuditoria::record('invite', $target);

            return $invitaciones->invite($target);
        });

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function actualizar(Request $request, Usuario $usuario, ServicioInvitaciones $invitaciones): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $usuario, $invitaciones): array {
            $responsable = Usuario::lockForUpdate()->findOrFail($request->user()->id);
            $target = Usuario::query()->lockForUpdate()->findOrFail($usuario->id);

            abort_unless($responsable->tienePermiso('usuarios.gestionar') && $this->puedeAdministrar($responsable, $target), 403, 'No puedes modificar esta cuenta.');

            $datos = $this->validated($request, $target);
            $this->autorizarAsignacionAcceso($responsable, $datos, $target);

            if ($target->activacion_pendiente && $target->rol !== $datos['rol']) {
                throw ValidationException::withMessages(['rol' => 'El rol de una invitación pendiente debe conservarse hasta su activación.']);
            }
            $emailChanged = array_key_exists('email', $datos) && $datos['email'] !== $target->email;
            $assignedProperties = $target->ids_inmuebles ?? [];
            $scopeChanged = array_diff($assignedProperties, $datos['ids_inmuebles']) || array_diff($datos['ids_inmuebles'], $assignedProperties);
            $renewResident = $scopeChanged && $target->activacion_pendiente && $target->rol === 'resident';
            if ($emailChanged && (! $target->activacion_pendiente || $target->rol === 'resident')) {
                throw ValidationException::withMessages(['email' => 'El correo de acceso pertenece al titular de la cuenta.']);
            }
            if (($emailChanged || ! $datos['activo']) && $target->email) {
                Password::deleteToken($target);
            }
            if (! $datos['activo']) {
                $target->forceFill(['huella_invitacion' => null, 'vencimiento_invitacion' => null]);
                if ($target->activacion_pendiente && $target->rol === 'resident') {
                    $target->email = null;
                    unset($datos['email']);
                }
            }
            $target->update($datos);
            RegistroAuditoria::record('update', $target, $target->only(['rol', 'activo', 'permisos', 'ids_inmuebles']));

            return ['user' => $target] + ($emailChanged || $renewResident ? $invitaciones->invite($target) : []);
        }, 3);

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Usuario $usuario = null): array
    {
        if ($request->filled('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'email' => [$usuario ? 'sometimes' : ($request->input('rol') === 'resident' ? 'prohibited' : 'required'), 'nullable', 'email', 'max:255', Rule::unique('usuarios')->ignore($usuario?->id)],
            'password' => ['prohibited'],
            'rol' => ['sometimes', Rule::in(['superuser', 'admin', 'assistant', 'resident'])],
            'activo' => ['sometimes', 'boolean'],
            'permisos' => ['sometimes', 'array'],
            'permisos.*' => ['string', 'distinct', Rule::in(Usuario::PERMISOS)],
            'ids_inmuebles' => ['sometimes', 'array'],
            'ids_inmuebles.*' => ['integer', 'distinct', Rule::exists('inmuebles', 'id')],
        ], [
            'password.prohibited' => 'Cada persona define su propia contraseña desde el enlace privado.',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'ids_inmuebles.*.exists' => 'Uno de los inmuebles seleccionados no existe.',
        ]);

        $datos['rol'] ??= $usuario?->rol ?? 'assistant';
        $datos['activo'] ??= $usuario?->activo ?? true;
        $datos['permisos'] ??= array_values(array_intersect($usuario?->permisos ?? [], Usuario::PERMISOS));
        $datos['ids_inmuebles'] = array_map('intval', $datos['ids_inmuebles'] ?? $usuario?->ids_inmuebles ?? []);
        if ($datos['rol'] === 'resident') {
            $datos['permisos'] = [];
            if ($datos['ids_inmuebles'] === []) {
                throw ValidationException::withMessages(['ids_inmuebles' => 'Asigna al menos un TH al residente.']);
            }
        }

        unset($datos['password']);
        if ($usuario && array_key_exists('email', $datos) && $datos['email'] === null && $usuario->email !== null) {
            throw ValidationException::withMessages(['email' => 'El correo de acceso no puede quedar vacío.']);
        }

        return $datos;
    }

    /** @param array<string, mixed> $datos */
    private function autorizarAsignacionAcceso(Usuario $responsable, array $datos, ?Usuario $target = null): void
    {
        if ($target?->is($responsable)) {
            foreach (['rol', 'activo', 'permisos', 'ids_inmuebles'] as $field) {
                $actual = $responsable->{$field};
                $requested = $datos[$field];
                if ($field === 'permisos') {
                    $actual = array_intersect($actual ?? [], Usuario::PERMISOS);
                }
                if (in_array($field, ['permisos', 'ids_inmuebles'], true)) {
                    $actual ??= [];
                    sort($actual);
                    sort($requested);
                }
                if ($requested !== $actual) {
                    throw ValidationException::withMessages([$field => 'Tu propio acceso debe modificarlo otra cuenta autorizada.']);
                }
            }

            return;
        }

        if ($responsable->rol !== 'superuser' && in_array($datos['rol'], ['superuser', 'admin'], true)) {
            abort(403, 'Se requiere autorización para gestionar administradores.');
        }

        if (array_diff($datos['permisos'], $responsable->capabilities())) {
            abort(403, 'Solo puedes asignar permisos que posee tu cuenta.');
        }

        if (! $responsable->tieneAccesoGlobalAInmuebles()
            && array_diff($datos['ids_inmuebles'], array_map('intval', $responsable->ids_inmuebles ?? []))) {
            abort(403, 'Solo puedes asignar inmuebles incluidos en tu alcance.');
        }
    }

    private function puedeAdministrar(Usuario $responsable, Usuario $target): bool
    {
        if ($responsable->rol === 'superuser' || $responsable->is($target)) {
            return true;
        }

        if (in_array($target->rol, ['superuser', 'admin'], true)
            || array_diff(array_intersect($target->permisos ?? [], Usuario::PERMISOS), $responsable->capabilities())) {
            return false;
        }

        return $responsable->tieneAccesoGlobalAInmuebles()
            || (! $target->tieneAccesoGlobalAInmuebles()
                && ! array_diff($target->ids_inmuebles ?? [], $responsable->ids_inmuebles ?? []));
    }
}
