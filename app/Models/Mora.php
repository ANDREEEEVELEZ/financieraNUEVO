<?php

namespace App\Models;

use App\Enums\EstadoMora;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mora extends DomainModel
{
    protected $table = 'moras';

    protected $fillable = [
        'cuota_individual_id',
        'dias_atraso',
        'monto_mora',
        'fecha_calculo',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'cuota_individual_id' => 'integer',
            'dias_atraso' => 'integer',
            'monto_mora' => 'decimal:2',
            'fecha_calculo' => 'date',
            'estado' => EstadoMora::class,
        ];
    }

    public function cuotaIndividual(): BelongsTo
    {
        return $this->belongsTo(CuotaIndividual::class, 'cuota_individual_id');
    }
}
