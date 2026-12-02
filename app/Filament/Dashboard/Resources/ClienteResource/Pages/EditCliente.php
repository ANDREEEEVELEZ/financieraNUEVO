<?php

namespace App\Filament\Dashboard\Resources\ClienteResource\Pages;

use App\Aplicacion\Cartera\ClienteService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\ClienteResource;
use DomainException;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EditCliente extends EditRecord
{
    protected static string $resource = ClienteResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['persona'] = $this->record->persona?->only([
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
        ]) ?? [];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(ClienteService::class)->update($record, $data, Filament::auth()->user());
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['data.asesor_id' => $exception->getMessage()]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('activar')
                ->label('Activar')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->estado === EstadoRegistro::Inactivo)
                ->requiresConfirmation()
                ->modalHeading('¿Activar cliente?')
                ->modalSubmitActionLabel('Sí, activar')
                ->action(function (): void {
                    Gate::authorize('update', $this->record);

                    // A reactivated client does not keep a stale retirement motivo.
                    $this->record->update([
                        'estado' => EstadoRegistro::Activo,
                        'motivo_retiro' => null,
                    ]);
                }),
            Actions\Action::make('inactivar')
                ->label('Inactivar')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->estado === EstadoRegistro::Activo)
                ->form([
                    Textarea::make('motivo')
                        ->label('Motivo del retiro')
                        ->required()
                        ->maxLength(255)
                        ->rows(2),
                ])
                ->modalHeading('¿Inactivar cliente?')
                ->modalDescription('El cliente quedará inactivo, dejará de aparecer en selectores nuevos y su historial se mantendrá en el sistema.')
                ->modalSubmitActionLabel('Sí, inactivar')
                ->action(function (array $data): void {
                    Gate::authorize('update', $this->record);

                    try {
                        app(ClienteService::class)->retirar($this->record, $data['motivo']);
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se pudo inactivar el cliente')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    $this->redirect(static::getResource()::getUrl('index'));
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
