<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['nombre', 'email', 'password', 'rol', 'activo', 'permisos', 'ids_inmuebles'])]
#[Hidden(['password', 'remember_token', 'huella_invitacion', 'gestiona_administradores'])]
class Usuario extends Authenticatable
{
    protected $table = 'usuarios';

    public const PERMISOS = [
        'comunidad.consultar', 'comunidad.gestionar', 'finanzas.consultar', 'finanzas.gestionar',
        'pagos.consultar', 'pagos.gestionar', 'tesoreria.consultar', 'tesoreria.gestionar',
        'reportes.consultar', 'comunicaciones.gestionar', 'usuarios.gestionar',
    ];

    protected $attributes = [
        'rol' => 'assistant',
        'activo' => true,
        'activacion_pendiente' => false,
        'permisos' => '[]',
        'ids_inmuebles' => '[]',
    ];

    protected $appends = ['capabilities'];

    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable;

    /**
     * Define los atributos que requieren conversión de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'activacion_pendiente' => 'boolean',
            'vencimiento_invitacion' => 'datetime',
            'permisos' => 'array',
            'ids_inmuebles' => 'array',
        ];
    }

    /** @return list<string>|null */
    public function getPermisosAttribute(?string $valor): ?array
    {
        if ($valor === null) {
            return null;
        }
        return array_map(static fn (string $permiso): string => \App\Services\VocabularioApi::PERMISOS[$permiso] ?? $permiso, json_decode($valor, true, flags: JSON_THROW_ON_ERROR));
    }

    /** @param list<string>|null $permisos */
    public function setPermisosAttribute(?array $permisos): void
    {
        $anteriores = array_flip(\App\Services\VocabularioApi::PERMISOS);
        $this->attributes['permisos'] = $permisos === null ? null : json_encode(array_map(
            static fn (string $permiso): string => $anteriores[$permiso] ?? $permiso,
            $permisos
        ), JSON_THROW_ON_ERROR);
    }

    public function tienePermiso(string $permiso): bool
    {
        $permiso = \App\Services\VocabularioApi::PERMISOS[$permiso] ?? $permiso;
        if (! $this->activo || $this->activacion_pendiente || $this->rol === 'resident') {
            return false;
        }

        if ($permiso === 'configuracion.gestionar') {
            return $this->rol === 'superuser';
        }

        if (! in_array($permiso, self::PERMISOS, true)) {
            return false;
        }

        if (in_array($this->rol, ['superuser', 'admin'], true)) {
            return true;
        }

        if (in_array($permiso, $this->permisos ?? [], true)) {
            return true;
        }

        return str_ends_with($permiso, '.consultar')
            && in_array(str_replace('.consultar', '.gestionar', $permiso), $this->permisos ?? [], true);
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        return array_values(array_filter([...self::PERMISOS, 'configuracion.gestionar'], fn (string $permiso): bool => $this->tienePermiso($permiso)));
    }

    /** @return list<string> */
    public function getCapabilitiesAttribute(): array
    {
        return $this->capabilities();
    }

    public function tieneAccesoGlobalAInmuebles(): bool
    {
        return $this->tienePermiso('comunidad.gestionar') || $this->tienePermiso('finanzas.gestionar');
    }

    public function puedeAccederAlInmueble(int $idInmueble): bool
    {
        return $this->activo && ($this->tieneAccesoGlobalAInmuebles()
            || in_array($idInmueble, array_map('intval', $this->ids_inmuebles ?? []), true));
    }
}
