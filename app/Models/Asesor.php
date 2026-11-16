<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asesor extends DomainModel
{
    protected $table = 'asesores';

    protected $fillable = [
        'persona_id',
        'user_id',
        'codigo_asesor',
        'fecha_ingreso',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'persona_id' => 'integer',
            'user_id' => 'integer',
            'fecha_ingreso' => 'date',
            'estado' => EstadoRegistro::class,
        ];
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }
}
