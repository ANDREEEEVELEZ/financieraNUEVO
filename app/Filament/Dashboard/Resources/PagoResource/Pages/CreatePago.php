<?php

namespace App\Filament\Dashboard\Resources\PagoResource\Pages;

use App\Filament\Dashboard\Resources\PagoResource;
use App\Models\Prestamo;
use App\Models\User;
use App\Services\PagoService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Collection form. The record is created by PagoService::registrar(), inside
 * its own transaction; the page never writes Pago or DetallePago rows itself.
 */
class CreatePago extends CreateRecord
{
    protected static string $resource = PagoResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);

        $prestamo = Prestamo::query()->findOrFail($data['prestamo_id']);

        $detalles = collect($data['detalles'] ?? [])
            ->map(fn (array $detalle): array => [
                'cuota_individual_id' => (int) $detalle['cuota_individual_id'],
                'monto_capital' => (string) ($detalle['monto_capital'] ?? '0.00'),
                'monto_interes' => (string) ($detalle['monto_interes'] ?? '0.00'),
                'monto_mora' => (string) ($detalle['monto_mora'] ?? '0.00'),
            ])
            ->values()
            ->all();

        return app(PagoService::class)->registrar(
            $prestamo,
            $actor,
            (string) $data['monto'],
            $detalles,
            (string) ($data['metodo'] ?? 'efectivo'),
            blank($data['codigo_operacion'] ?? null) ? null : (string) $data['codigo_operacion'],
        );
    }
}
