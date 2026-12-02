<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participacion extends DomainModel
{
    protected $table = 'participaciones';

    protected $fillable = [
        'prestamo_id',
        'cliente_id',
        'monto_participacion',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'prestamo_id' => 'integer',
            'cliente_id' => 'integer',
            'monto_participacion' => 'decimal:2',
        ];
    }

    public function prestamo(): BelongsTo
    {
        return $this->belongsTo(Prestamo::class, 'prestamo_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CuotaIndividual::class, 'participacion_id');
    }
}
