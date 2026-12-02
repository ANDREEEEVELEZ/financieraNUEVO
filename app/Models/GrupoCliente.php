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
        return (string) $this->rol === self::ROL_LIDER;
    }

    /**
     * Latest fecha_ingreso among the current memberships of the given
     * clients: the minimum date a departure form may accept
     * (INV-MEM-2: fecha_salida is never before fecha_ingreso).
     */
    public static function fechaIngresoMaximaVigente(mixed $groupId, array $clientIds): ?string
    {
        return static::query()
            ->where('grupo_id', $groupId)
            ->whereIn('cliente_id', $clientIds)
            ->whereNull('fecha_salida')
            ->max('fecha_ingreso');
    }

    public function isActive(): bool
    {
        return $this->fecha_salida === null && $this->estado === EstadoRegistro::Activo;
    }
}
