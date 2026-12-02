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
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListGrupos extends ListRecords
{
    protected static string $resource = GrupoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->icon('heroicon-o-plus-circle'),
            Actions\Action::make('removerIntegrantes')
                ->label('Remover integrantes')
                ->icon('heroicon-o-user-minus')
                ->color('danger')
                ->visible(fn (): bool => $this->puedeGestionarGrupos())
                ->form([
                    Select::make('grupo_id')
                        ->label('Grupo')
                        ->options(fn (): array => $this->gruposGestionables())
                        ->searchable()
                        ->live()
                        ->required(),
                    Select::make('cliente_id')
                        ->label('Integrantes a remover')
                        ->live()
                        ->options(fn (callable $get): array => $this->integrantesDeGrupo($get('grupo_id')))
                        ->multiple()
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha_salida')
                        ->label('Fecha de salida')
                        ->minDate(fn (\Filament\Forms\Get $get): ?string => GrupoCliente::fechaIngresoMaximaVigente($get('grupo_id'), (array) $get('cliente_id')))
                        ->default(now())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $grupo = Grupo::findOrFail($data['grupo_id']);

                    Gate::authorize('update', $grupo);

                    try {
                        app(GrupoMembershipService::class)->removeMembers($grupo, $data['cliente_id'], $data['fecha_salida']);
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('No se pudieron remover los integrantes')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Integrantes removidos')
                        ->body('Las membresías se cerraron y quedaron en el historial del grupo.')
                        ->send();
                })
                ->requiresConfirmation()
                ->modalHeading('Confirmar remoción de integrantes')
                ->modalDescription('¿Estás seguro de que deseas remover los integrantes seleccionados?'),
            Actions\Action::make('transferirIntegrante')
                ->label('Transferir integrante')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->visible(fn (): bool => $this->puedeGestionarGrupos())
                ->form([
                    Select::make('grupo_origen_id')
                        ->label('Grupo origen')
                        ->options(fn (): array => $this->gruposGestionables())
                        ->searchable()
                        ->live()
                        ->required(),
                    Select::make('cliente_id')
                        ->label('Cliente a transferir')
                        ->live()
                        ->options(fn (callable $get): array => $this->integrantesDeGrupo($get('grupo_origen_id')))
                        ->searchable()
                        ->required(),
                    Select::make('grupo_destino_id')
                        ->label('Grupo destino')
                        ->options(fn (callable $get): array => $this->gruposDestino($get('grupo_origen_id')))
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha_salida')
                        ->label('Fecha de transferencia')
                        ->minDate(fn (\Filament\Forms\Get $get): ?string => GrupoCliente::fechaIngresoMaximaVigente($get('grupo_origen_id'), (array) $get('cliente_id')))
                        ->default(now())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $origen = Grupo::findOrFail($data['grupo_origen_id']);
                    $destino = Grupo::findOrFail($data['grupo_destino_id']);

                    Gate::authorize('update', $origen);
                    Gate::authorize('update', $destino);

                    try {
                        app(GrupoMembershipService::class)->transferMember(
                            $origen,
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
                })
                ->requiresConfirmation()
                ->modalHeading('Confirmar transferencia de integrante')
                ->modalDescription('¿Estás seguro de que deseas transferir este integrante al grupo destino?'),
        ];
    }

    private function puedeGestionarGrupos(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('viewAny', Grupo::class);
    }

    private function gruposGestionables(): array
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return [];
        }

        return Grupo::query()
            ->visiblePorUsuario($user)
            ->where('estado', EstadoRegistro::Activo->value)
            ->whereHas('clientes')
            ->whereDoesntHave('prestamos', fn ($query) => $query
                ->whereIn('estado', Grupo::estadosPrestamoNoTerminales()))
            ->withCount('clientes')
            ->orderBy('nombre')
            ->get()
            ->mapWithKeys(fn (Grupo $grupo): array => [
                $grupo->id => "{$grupo->nombre} ({$grupo->clientes_count} integrantes)",
            ])
            ->all();
    }

    private function integrantesDeGrupo(mixed $grupoId): array
    {
        $user = Filament::auth()->user();

        if (blank($grupoId) || $user === null) {
            return [];
        }

        $grupo = Grupo::query()->visiblePorUsuario($user)->find($grupoId);

        if ($grupo === null) {
            return [];
        }

        return $grupo->clientes()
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

    private function gruposDestino(mixed $origenId): array
    {
        $user = Filament::auth()->user();

        if (blank($origenId) || $user === null) {
            return [];
        }

        return Grupo::query()
            ->visiblePorUsuario($user)
            ->whereKeyNot($origenId)
            ->where('estado', EstadoRegistro::Activo->value)
            ->whereDoesntHave('prestamos', fn ($query) => $query
                ->whereIn('estado', Grupo::estadosPrestamoNoTerminales()))
            ->orderBy('nombre')
            ->pluck('nombre', 'id')
            ->all();
    }
}
