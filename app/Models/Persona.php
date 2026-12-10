<?php

namespace App\Models;

use Database\Factories\PersonaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nombre', 'numero_identidad', 'email', 'telefono'])]
class Persona extends Model
{
    protected $table = 'personas';

    /** @use HasFactory<PersonaFactory> */
    use HasFactory;

    public function occupancies(): HasMany
    {
        return $this->hasMany(Ocupacion::class, 'persona_id');
    }
}
