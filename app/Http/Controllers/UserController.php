<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Property;
use App\Models\User;
use App\Services\AccountInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $properties = Property::query()->orderBy('code');

        if (! $actor->hasGlobalPropertyAccess()) {
            $properties->whereIn('id', $actor->property_ids ?? []);
        }

        return response()->json([
            'users' => User::query()->orderBy('name')->get()
                ->filter(fn (User $user): bool => $this->mayManage($actor, $user))->values(),
            'permissions' => $actor->capabilities(),
            'properties' => $properties->get(['id', 'code']),
        ]);
    }

    public function store(Request $request, AccountInvitationService $invitations): JsonResponse
    {
        $data = $this->validated($request);
        $this->authorizeAccessAssignment($request->user(), $data);
        $result = DB::transaction(function () use ($data, $invitations): array {
            $user = new User($data);
            $user->forceFill(['password' => Str::random(64), 'activation_pending' => true, 'manages_administrators' => $data['manages_administrators']])->save();
            AuditLog::record('create', $user, $user->only(['role', 'active', 'permissions', 'property_ids']));

            return ['user' => $user] + $invitations->invite($user);
        });

        return response()->json($result, 201)->header('Cache-Control', 'no-store');
    }

    public function reinvite(Request $request, User $user, AccountInvitationService $invitations): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $user, $invitations): array {
            $target = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($this->mayManage($request->user(), $target), 403);
            abort_unless($target->activation_pending && $target->active, 409, 'La cuenta debe estar habilitada y pendiente de activación.');
            AuditLog::record('invite', $target);

            return $invitations->invite($target);
        });

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, User $user, AccountInvitationService $invitations): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $user, $invitations): array {
            $principalAccounts = User::where('manages_administrators', true)->lockForUpdate()->get();
            $target = User::query()->lockForUpdate()->findOrFail($user->id);
            $actor = $request->user();

            abort_unless($this->mayManage($actor, $target), 403, 'No puedes modificar esta cuenta.');

            $data = $this->validated($request, $target);
            $this->authorizeAccessAssignment($actor, $data, $target);

            if ($target->manages_administrators && (! $data['manages_administrators'] || ! $data['active'])
                && $principalAccounts->where('active', true)->where('activation_pending', false)->where('id', '!=', $target->id)->isEmpty()) {
                throw ValidationException::withMessages(['role' => 'Debe quedar una cuenta habilitada que pueda gestionar administradores.']);
            }
            if ($target->activation_pending && $target->role !== $data['role']) {
                throw ValidationException::withMessages(['role' => 'El rol de una invitación pendiente debe conservarse hasta su activación.']);
            }
            $emailChanged = array_key_exists('email', $data) && $data['email'] !== $target->email;
            $assignedProperties = $target->property_ids ?? [];
            $scopeChanged = array_diff($assignedProperties, $data['property_ids']) || array_diff($data['property_ids'], $assignedProperties);
            $renewResident = $scopeChanged && $target->activation_pending && $target->role === 'resident';
            if ($emailChanged && (! $target->activation_pending || $target->role === 'resident')) {
                throw ValidationException::withMessages(['email' => 'El correo de acceso pertenece al titular de la cuenta.']);
            }
            if (($emailChanged || ! $data['active']) && $target->email) {
                Password::deleteToken($target);
            }
            if (! $data['active']) {
                $target->forceFill(['invitation_hash' => null, 'invitation_expires_at' => null]);
            }
            $target->manages_administrators = $data['manages_administrators'];
            $target->update($data);
            AuditLog::record('update', $target, $target->only(['role', 'active', 'permissions', 'property_ids']));

            return ['user' => $target] + ($emailChanged || $renewResident ? $invitations->invite($target) : []);
        });

        return response()->json($result);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        if ($request->filled('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [$user ? 'sometimes' : ($request->input('role') === 'resident' ? 'prohibited' : 'required'), 'nullable', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'password' => ['prohibited'],
            'role' => ['sometimes', Rule::in(['admin', 'assistant', 'resident'])],
            'active' => ['sometimes', 'boolean'],
            'manages_administrators' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(User::PERMISSIONS)],
            'property_ids' => ['sometimes', 'array'],
            'property_ids.*' => ['integer', 'distinct', Rule::exists('properties', 'id')],
        ], [
            'password.prohibited' => 'Cada persona define su propia contraseña desde el enlace privado.',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'property_ids.*.exists' => 'Uno de los inmuebles seleccionados no existe.',
        ]);

        $data['role'] ??= $user?->role ?? 'assistant';
        $data['manages_administrators'] = $data['role'] === 'admin' && ($data['manages_administrators'] ?? $user?->manages_administrators ?? false);
        $data['active'] ??= $user?->active ?? true;
        $data['permissions'] ??= $user?->permissions ?? [];
        $data['property_ids'] = array_map('intval', $data['property_ids'] ?? $user?->property_ids ?? []);
        if ($data['role'] === 'resident') {
            $data['permissions'] = [];
            if ($data['property_ids'] === []) {
                throw ValidationException::withMessages(['property_ids' => 'Asigna al menos un TH al residente.']);
            }
        }

        unset($data['password']);
        if ($user && array_key_exists('email', $data) && $data['email'] === null && $user->email !== null) {
            throw ValidationException::withMessages(['email' => 'El correo de acceso no puede quedar vacío.']);
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function authorizeAccessAssignment(User $actor, array $data, ?User $target = null): void
    {
        if ($target?->is($actor)) {
            foreach (['role', 'active', 'manages_administrators', 'permissions', 'property_ids'] as $field) {
                $current = $actor->{$field};
                $requested = $data[$field];
                if (in_array($field, ['permissions', 'property_ids'], true)) {
                    $current ??= [];
                    sort($current);
                    sort($requested);
                }
                if ($requested !== $current) {
                    throw ValidationException::withMessages([$field => 'Tu propio acceso debe modificarlo otra cuenta autorizada.']);
                }
            }

            return;
        }

        if (! $actor->manages_administrators && $data['role'] === 'admin') {
            abort(403, 'Se requiere autorización para gestionar administradores.');
        }

        if (array_diff($data['permissions'], $actor->capabilities())) {
            abort(403, 'Solo puedes asignar permisos que posee tu cuenta.');
        }

        if (! $actor->hasGlobalPropertyAccess()
            && array_diff($data['property_ids'], array_map('intval', $actor->property_ids ?? []))) {
            abort(403, 'Solo puedes asignar inmuebles incluidos en tu alcance.');
        }
    }

    private function mayManage(User $actor, User $target): bool
    {
        if ($actor->manages_administrators || $actor->is($target)) {
            return true;
        }

        if ($target->role === 'admin' || array_diff($target->permissions ?? [], $actor->capabilities())) {
            return false;
        }

        return $actor->hasGlobalPropertyAccess()
            || (! $target->hasGlobalPropertyAccess()
                && ! array_diff($target->property_ids ?? [], $actor->property_ids ?? []));
    }
}
