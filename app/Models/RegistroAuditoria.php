<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistroAuditoria extends Model
{
    protected $table = 'registros_auditoria';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['detalles' => 'array'];
    }

    public static function record(string $action, Model $model, array $details = []): void
    {
        static::create(['usuario_id' => auth()->id(), 'accion' => $action, 'entidad' => $model->getTable(), 'entidad_id' => $model->getKey(), 'detalles' => $details]);
    }
}
