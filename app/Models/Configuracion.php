<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class Configuracion extends Model
{
    protected $table = 'configuraciones';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['valor' => 'json'];
    }

    private const DEFAULTS = [
        'condominium_name' => 'Condominio',
        'rif' => '',
        'units_count' => 90,
        'contact_email' => '',
        'bank_instructions' => '',
        'notes' => 'El pago se realiza en bolívares a la tasa BCV de la fecha de la transferencia.',
        'demo' => false,
    ];

    public static function nombreCondominio(): string
    {
        return static::where('clave_configuracion', 'condominium_name')->value('valor') ?? self::DEFAULTS['condominium_name'];
    }

    public static function values(): array
    {
        return array_replace(self::DEFAULTS, static::whereIn('clave_configuracion', array_keys(self::DEFAULTS))->get()->pluck('valor', 'clave_configuracion')->all());
    }

    /** @return array<string, mixed> */
    public static function visiblePara(?Usuario $usuario): array
    {
        if (! $usuario || ! $usuario->activo || $usuario->activacion_pendiente) {
            return ['condominium_name' => static::nombreCondominio()];
        }

        $valores = static::values();

        return $usuario->rol === 'resident'
            ? Arr::only($valores, ['condominium_name', 'bank_instructions'])
            : $valores;
    }
}
