<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Persona extends DomainModel
{
    protected $table = 'personas';

    protected $fillable = [
        'dni',
        'nombre',
        'apellidos',
        'sexo',
        'fecha_nacimiento',
        'celular',
        'correo',
        'direccion',
        'distrito',
        'estado_civil',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'estado' => EstadoRegistro::class,
        ];
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'persona_id');
    }

    public function asesor(): HasOne
    {
        return $this->hasOne(Asesor::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }
}
