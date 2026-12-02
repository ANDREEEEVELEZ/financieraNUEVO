<?php

namespace App\Filament\Dashboard\Resources\GrupoResource\Pages;

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\GrupoResource;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use DomainException;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;

class EditGrupo extends EditRecord
{
    protected static string $resource = GrupoResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // An advisor may reassign their own group (dominio §3 row 9); when the
        // form does not carry the field the record's owner stays.
        $data['asesor_id'] ??= $this->record->asesor_id;

        return $data;
    }

    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model
    {
        return app(GrupoMembershipService::class)->updateGroup($record, $data, Filament::auth()->user());
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('agregarIntegrante')
                ->label('Agregar integrante')
                ->icon('heroicon-o-user-plus')
                ->color('success')
                ->visible(fn (): bool => $this->canManageMembers())
                ->form([
                    Select::make('cliente_id')
                        ->label('Cliente')
                        ->options(fn (): array => $this->availableClients())
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha_ingreso')
                        ->label('Fecha de ingreso')
                        ->default(now())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('update', $this->record);

                    try {
                        app(GrupoMembershipService::class)->addMember(
                            $this->record,
                            Cliente::findOrFail($data['cliente_id']),
                            $data['fecha_ingreso'],
                        );
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se pudo agregar al integrante')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Integrante agregado')
                        ->send();

                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->record]));
                }),
            Actions\Action::make('removerIntegrante')
                ->label('Remover integrante')
                ->icon('heroicon-o-user-minus')
                ->color('danger')
                ->visible(fn (): bool => $this->canManageMembers())
                ->form([
                    Select::make('cliente_id')
                        ->label('Integrante')
                        ->options(fn (): array => $this->integrantesOptions())
                        ->live()
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha_salida')
                        ->label('Fecha de salida')
                        ->minDate(fn (\Filament\Forms\Get $get): ?string => GrupoResource::departureDateMinimum($this->record->id, (array) $get('cliente_id')))
                        ->default(now())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('update', $this->record);

                    try {
                        app(GrupoMembershipService::class)->removeMember(
                            $this->record,
                            Cliente::findOrFail($data['cliente_id']),
                            $data['fecha_salida'],
                        );
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se pudo remover al integrante')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Integrante removido')
                        ->body('La membresía se cerró y quedó en el historial del grupo.')
                        ->send();

                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->record]));
                }),
            Actions\Action::make('transferirIntegrante')
                ->label('Transferir integrante')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->visible(fn (): bool => $this->canManageMembers())
                ->form([
                    Select::make('cliente_id')
                        ->label('Integrante')
                        ->options(fn (): array => $this->integrantesOptions())
                        ->live()
                        ->searchable()
                        ->required(),
                    Select::make('grupo_destino_id')
                        ->label('Grupo destino')
                        ->options(fn (): array => $this->gruposDestinoOptions())
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha_salida')
                        ->label('Fecha de transferencia')
                        ->minDate(fn (\Filament\Forms\Get $get): ?string => GrupoResource::departureDateMinimum($this->record->id, (array) $get('cliente_id')))
                        ->default(now())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('update', $this->record);

                    $destino = Grupo::findOrFail($data['grupo_destino_id']);
                    Gate::authorize('update', $destino);

                    try {
                        app(GrupoMembershipService::class)->transferMember(
                            $this->record,
                            $destino,
                            Cliente::findOrFail($data['cliente_id']),
                            $data['fecha_salida'],
                            Filament::auth()->user(),
                        );
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se pudo transferir al integrante')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Integrante transferido')
                        ->body('La membresía anterior se cerró y se creó una nueva en el grupo destino.')
                        ->send();

                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->record]));
                }),
            Actions\Action::make('activar')
                ->label('Activar')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->estado === EstadoRegistro::Inactivo)
                ->requiresConfirmation()
                ->modalHeading('¿Activar grupo?')
                ->modalSubmitActionLabel('Sí, activar')
                ->form(fn (): array => GrupoResource::activationForm($this->record))
                ->action(function (array $data): void {
                    Gate::authorize('update', $this->record);

                    try {
                        app(GrupoMembershipService::class)->activateGroup($this->record, $data['clientes'], $data['lider_grupal'], $data['fecha_ingreso']);
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title('No se puede activar el grupo')->body($exception->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title('Grupo activado')->send();
                }),
            Actions\Action::make('inactivar')
                ->label('Inactivar grupo')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->estado === EstadoRegistro::Activo)
                ->requiresConfirmation()
                ->modalHeading('¿Inactivar grupo?')
                ->modalDescription('Se cerrarán las membresías actuales y el grupo quedará inactivo. El historial se conserva.')
                ->modalSubmitActionLabel('Sí, inactivar')
                ->action(function (): void {
                    Gate::authorize('update', $this->record);

                    try {
                        app(GrupoMembershipService::class)->retireGroup($this->record);
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se puede inactivar el grupo')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Grupo inactivado')
                        ->body('El grupo y sus membresías actuales fueron cerrados, conservando el historial.')
                        ->send();

                    $this->redirect(static::getResource()::getUrl('index'));
                }),
        ];
    }

    private function canManageMembers(): bool
    {
        return $this->record->estado === EstadoRegistro::Activo
            && ! $this->record->tienePrestamosNoTerminados()
            && (Filament::auth()->user()?->can('update', $this->record) ?? false);
    }

    private function availableClients(): array
    {
        $user = Filament::auth()->user();

        if ($user === null || $this->record->asesor_id === null) {
            return [];
        }

        return Cliente::query()
            ->visiblePorUsuario($user)
            ->where('asesor_id', $this->record->asesor_id)
            ->where('estado', EstadoRegistro::Activo->value)
            ->whereDoesntHave('gruposActuales')
            ->with('persona')
            ->get()
            ->mapWithKeys(fn (Cliente $cliente): array => [
                $cliente->id => GrupoResource::clienteLabel($cliente),
            ])
            ->all();
    }

    private function integrantesOptions(): array
    {
        return $this->record->clientes()
            ->with('persona')
            ->get()
            ->mapWithKeys(function (Cliente $cliente): array {
                $isLeader = $cliente->pivot->rol === GrupoCliente::ROL_LIDER;

                return [
                    $cliente->id => GrupoResource::clienteLabel($cliente).($isLeader ? ' (LÍDER)' : ''),
                ];
            })
            ->all();
    }

    private function gruposDestinoOptions(): array
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return [];
        }

        return Grupo::query()
            ->visiblePorUsuario($user)
            ->whereKeyNot($this->record->getKey())
            ->where('estado', EstadoRegistro::Activo->value)
            ->whereDoesntHave('prestamos', fn ($query) => $query
                ->whereIn('estado', Grupo::ESTADOS_PRESTAMO_NO_TERMINALES))
            ->orderBy('nombre')
            ->pluck('nombre', 'id')
            ->all();
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
