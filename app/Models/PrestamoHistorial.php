<?php

namespace App\Models;

use App\Enums\EstadoPrestamo;
use App\Models\Builders\ReadOnlyBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only audit trail for loan state transitions.
 *
 * Rows are created once and never updated or deleted. actor_id stays null
 * when the transition comes from the system instead of an authenticated user.
 */
class PrestamoHistorial extends DomainModel
{
    protected $table = 'prestamo_historial';

    public const UPDATED_AT = null;

    protected $fillable = [
        'prestamo_id',
        'desde',
        'hacia',
        'actor_id',
        'motivo',
    ];

    protected function casts(): array
    {
        return [
            'prestamo_id' => 'integer',
            'desde' => EstadoPrestamo::class,
            'hacia' => EstadoPrestamo::class,
            'actor_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function newEloquentBuilder($query): ReadOnlyBuilder
    {
        return new ReadOnlyBuilder($query);
    }

    public function prestamo(): BelongsTo
    {
        return $this->belongsTo(Prestamo::class, 'prestamo_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('PrestamoHistorial is append-only and cannot be updated.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('PrestamoHistorial is append-only and cannot be deleted.');
    }

    public function forceDelete()
    {
        throw new LogicException('PrestamoHistorial is append-only and cannot be deleted.');
    }
}
