<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrupoCliente extends DomainModel
{
    public const ROL_LIDER = 'lider';

    public const ROL_MIEMBRO = 'miembro';

    protected $table = 'grupo_cliente';

    protected $fillable = [
        'grupo_id',
        'cliente_id',
        'rol',
        'fecha_ingreso',
        'fecha_salida',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'grupo_id' => 'integer',
            'cliente_id' => 'integer',
            'fecha_ingreso' => 'date',
            'fecha_salida' => 'date',
            'estado' => EstadoRegistro::class,
        ];
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function isLeader(): bool
    {
        return in_array(mb_strtolower((string) $this->rol), [self::ROL_LIDER, 'líder grupal'], true);
    }

    public function isActive(): bool
    {
        return $this->fecha_salida === null && $this->estado === EstadoRegistro::Activo;
    }
}
