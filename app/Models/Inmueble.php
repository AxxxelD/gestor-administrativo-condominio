<?php

namespace App\Models;

use Database\Factories\InmuebleFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['codigo', 'estado_ocupacion', 'activo', 'fecha_apertura'])]
class Inmueble extends Model
{
    protected $table = 'inmuebles';

    /** @use HasFactory<InmuebleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'fecha_apertura' => 'date:Y-m-d',
        ];
    }

    /**
     * @param  Collection<int, Inmueble>  $inmuebles
     */
    public static function asignarNombresResponsables(Collection $inmuebles, ?string $enFecha = null): void
    {
        if ($inmuebles->isEmpty()) {
            return;
        }

        $date = $enFecha ?? today()->toDateString();
        $ocupacionesPorInmueble = Ocupacion::query()
            ->with('person:id,nombre')
            ->whereIn('inmueble_id', $inmuebles->pluck('id')->all())
            ->whereDate('fecha_inicio', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $date);
            })
            ->orderBy('id')
            ->get()
            ->groupBy('inmueble_id');

        foreach ($inmuebles as $inmueble) {
            /** @var Collection<int, Ocupacion> $ocupaciones */
            $ocupaciones = $ocupacionesPorInmueble->get($inmueble->id, collect());
            $inmueble->setAttribute('responsible_name', self::resolverNombreResponsable($ocupaciones, $date));
        }
    }

    /**
     * @param  Collection<int, Ocupacion>  $ocupaciones
     */
    public static function resolverNombreResponsable(Collection $ocupaciones, ?string $enFecha = null): ?string
    {
        $date = $enFecha ?? today()->toDateString();
        $vigentes = $ocupaciones->filter(function (Ocupacion $ocupacion) use ($date): bool {
            $inicio = $ocupacion->fecha_inicio instanceof DateTimeInterface
                ? $ocupacion->fecha_inicio->format('Y-m-d')
                : substr((string) $ocupacion->fecha_inicio, 0, 10);
            $fin = $ocupacion->fecha_fin === null
                ? null
                : ($ocupacion->fecha_fin instanceof DateTimeInterface
                    ? $ocupacion->fecha_fin->format('Y-m-d')
                    : substr((string) $ocupacion->fecha_fin, 0, 10));

            return $inicio !== ''
                && $inicio <= $date
                && ($fin === null || $fin === '' || $fin >= $date);
        });

        $nombres = self::contactosDePago($vigentes)->pluck('person.nombre')->filter()->unique()->implode(', ');

        return $nombres === '' ? null : $nombres;
    }

    /** @param Collection<int, Ocupacion> $vigentes */
    public static function contactosDePago(Collection $vigentes): Collection
    {
        $inquilinos = $vigentes->where('vinculo', 'tenant')->where('responsable_pago', true);

        return $inquilinos->isEmpty() ? $vigentes->where('vinculo', 'owner') : $inquilinos;

    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(Ocupacion::class, 'inmueble_id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(Cargo::class, 'inmueble_id');
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CreditoInmueble::class, 'inmueble_id');
    }
}
