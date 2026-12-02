<?php

namespace App\Models;

use App\Enums\EstadoCategoria;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends DomainModel
{
    protected $table = 'categorias';

    protected $fillable = ['parent_id', 'nombre', 'tipo', 'estado'];

    protected $casts = ['estado' => EstadoCategoria::class];

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function hijas(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    protected function retire(): void
    {
        $this->estado = EstadoCategoria::Inactiva;
    }
}
