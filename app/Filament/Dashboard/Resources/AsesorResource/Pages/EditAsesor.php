<?php

namespace App\Filament\Dashboard\Resources\AsesorResource\Pages;

use App\Aplicacion\Cartera\AsesorService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\AsesorResource;
use DomainException;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class EditAsesor extends EditRecord
{
    protected static string $resource = AsesorResource::class;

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

        $data['user'] = $this->record->user?->only(['name', 'email']) ?? [];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AsesorService::class)->update($record, $data);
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
                ->modalHeading('Activar Asesor')
                ->modalSubmitActionLabel('Sí, activar')
                ->action(function (): void {
                    Gate::authorize('update', $this->record);

                    app(AsesorService::class)->setActive($this->record, true, assignRole: true);

                    Notification::make()
                        ->success()
                        ->title('Asesor activado')
                        ->send();
                }),
            Actions\Action::make('inactivar')
                ->label('Inactivar')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->estado === EstadoRegistro::Activo)
                ->requiresConfirmation()
                ->modalHeading('Inactivar Asesor')
                ->modalDescription('El asesor quedará inactivo y su información se mantendrá en el sistema.')
                ->modalSubmitActionLabel('Sí, inactivar')
                ->action(function (): void {
                    Gate::authorize('update', $this->record);

                    try {
                        app(AsesorService::class)->setActive($this->record, false);
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se puede inactivar')
                            ->body($exception->getMessage())
                            ->persistent()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Asesor inactivado')
                        ->body('El asesor fue retirado lógicamente y conserva su historial.')
                        ->send();

                    $this->redirect(static::getResource()::getUrl('index'));
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
