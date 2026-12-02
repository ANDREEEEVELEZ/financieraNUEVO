<?php

namespace App\Filament\Dashboard\Resources;

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\GrupoResource\Pages;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use Closure;
use DomainException;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class GrupoResource extends Resource
{
    protected static ?string $model = Grupo::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Datos del Grupo')
                    ->description('Información básica del grupo')
                    ->schema([
                        Forms\Components\Select::make('asesor_id')
                            ->label('Asesor')
                            ->live()
                            ->options(fn (): array => self::asesorOptions())
                            ->rules([\Illuminate\Validation\Rule::exists('asesores', 'id')->where('estado', EstadoRegistro::Activo->value)])
                            ->searchable()
                            ->preload()
                            ->required(fn (): bool => self::userHasAnyRole(['super_admin', 'Jefe de creditos']))
                            ->visible(fn (string $operation): bool => self::userHasAnyRole(['super_admin', 'Jefe de creditos'])
                                || ($operation === 'edit' && self::userHasAnyRole(['Asesor'])))
                            ->prefixIcon('heroicon-o-user'),
                        Forms\Components\TextInput::make('nombre')
                            ->label('Nombre del Grupo')
                            ->required()
                            ->maxLength(100)
                            ->prefixIcon('heroicon-o-tag'),
                        Forms\Components\DatePicker::make('fecha_registro')
                            ->label('Fecha de Registro')
                            ->required()
                            ->default(now())
                            ->prefixIcon('heroicon-o-calendar'),
                        Forms\Components\TextInput::make('calificacion')
                            ->label('Calificación')
                            ->maxLength(50)
                            ->prefixIcon('heroicon-o-star'),
                        Forms\Components\Select::make('estado')
                            ->label('Estado')
                            ->options(EstadoRegistro::class)
                            ->default(EstadoRegistro::Activo)
                            ->prefixIcon('heroicon-o-check-circle')
                            ->disabled(),
                    ])->columns(2),
                Forms\Components\Section::make('Integrantes del Grupo')
                    ->description('Selecciona los integrantes iniciales y su líder. Después podrás gestionarlos desde las acciones del grupo.')
                    ->icon('heroicon-o-user-group')
                    ->visibleOn('create')
                    ->schema([
                        Forms\Components\Select::make('clientes')
                            ->label('Integrantes')
                            ->prefixIcon('heroicon-o-user-plus')
                            ->multiple()
                            ->required()
                            ->searchable()
                            ->preload()
                            ->live()
                            ->options(fn (callable $get): array => self::clienteOptions($get('asesor_id')))
                            ->rules([
                                fn (): Closure => function (string $attribute, $value, Closure $fail): void {
                                    if (count((array) $value) < 2) {
                                        $fail('El grupo debe tener al menos 2 integrantes.');
                                    }
                                },
                                fn (callable $get): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                                    $ids = (array) $value;
                                    $available = array_map('strval', array_keys(self::clienteOptions($get('asesor_id'))));
                                    if (count(array_unique($ids)) !== count($ids) || array_diff(array_map('strval', $ids), $available) !== []) {
                                        $fail('Seleccione integrantes válidos y disponibles de la cartera.');
                                    }
                                },
                                fn (): Closure => function (string $attribute, $value, Closure $fail): void {
                                    $ids = (array) $value;

                                    if ($ids === []) {
                                        return;
                                    }

                                    $hasConflict = Cliente::query()
                                        ->whereIn('id', $ids)
                                        ->whereHas('gruposActuales')
                                        ->exists();

                                    if ($hasConflict) {
                                        $fail('Uno de los clientes seleccionados ya pertenece a un grupo activo.');
                                    }
                                },
                            ])
                            ->helperText('Solo se listan clientes activos que todavía no pertenecen a un grupo.'),
                        Forms\Components\Select::make('lider_grupal')
                            ->label('Líder Grupal')
                            ->prefixIcon('heroicon-o-user-circle')
                            ->required(fn (callable $get): bool => filled($get('clientes')))
                            ->visible(fn (callable $get): bool => filled($get('clientes')))
                            ->rules([
                                fn (callable $get): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                                    if (filled($value) && ! in_array($value, (array) $get('clientes'))) {
                                        $fail('El líder grupal debe ser uno de los integrantes seleccionados.');
                                    }
                                },
                            ])
                            ->options(function (callable $get): array {
                                $ids = $get('clientes') ?? [];

                                if (blank($ids)) {
                                    return [];
                                }

                                return Cliente::query()
                                    ->whereIn('clientes.id', $ids)
                                    ->with('persona')
                                    ->get()
                                    ->mapWithKeys(fn (Cliente $cliente): array => [
                                        $cliente->id => self::clienteLabel($cliente),
                                    ])
                                    ->all();
                            }),
                        Forms\Components\Placeholder::make('integrantes_count')
                            ->label('Número de Integrantes')
                            ->content(fn (callable $get): string => (string) count($get('clientes') ?? [])),
                        Forms\Components\Placeholder::make('info_integrantes')
                            ->label('Instrucciones')
                            ->content('El grupo requiere un mínimo de 2 integrantes. El líder debe ser uno de los integrantes seleccionados.')
                            ->columnSpanFull(),
                    ])->columns(2),
                Forms\Components\Section::make('Restricciones y Ex-integrantes')
                    ->visibleOn('edit')
                    ->schema([
                        Forms\Components\Placeholder::make('restriccion_prestamos')
                            ->label('Información importante')
                            ->content(fn (?Grupo $record): string => $record?->tienePrestamosNoTerminados()
                                ? 'Este grupo tiene préstamos no terminados. No se pueden modificar sus integrantes.'
                                : 'Este grupo no tiene préstamos activos. Se pueden modificar sus integrantes con las acciones de la cabecera.')
                            ->columnSpanFull(),
                        Forms\Components\Placeholder::make('ex_integrantes_info')
                            ->label('Ex-integrantes')
                            ->content(fn (?Grupo $record): string => $record?->ex_integrantes_nombres ?: 'Ninguno'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $columns = [
            Tables\Columns\TextColumn::make('nombre')
                ->label('Grupo')
                ->searchable()
                ->sortable(),
            Tables\Columns\TextColumn::make('miembros_actuales')
                ->label('N° Integrantes')
                ->getStateUsing(fn (Grupo $record): int => (int) ($record->clientes_count ?? $record->clientes()->count())),
            Tables\Columns\TextColumn::make('fecha_registro')
                ->label('Fecha de Registro')
                ->date('d/m/Y')
                ->sortable(),
            Tables\Columns\TextColumn::make('estado')
                ->label('Estado')
                ->badge()
                ->formatStateUsing(fn (EstadoRegistro $state): string => $state->label())
                ->color(fn (EstadoRegistro $state): string => $state->isActive() ? 'success' : 'danger'),
            Tables\Columns\TextColumn::make('integrantes_nombres')
                ->label('Integrantes')
                ->limit(50)
                ->tooltip(fn (Grupo $record): string => $record->integrantes_nombres),
            Tables\Columns\TextColumn::make('lider')
                ->label('Líder Grupal')
                ->getStateUsing(function (Grupo $record): string {
                    $lider = $record->clientes->loadMissing('persona')
                        ->first(fn (Cliente $cliente): bool => $cliente->pivot->rol === GrupoCliente::ROL_LIDER);

                    return $lider?->persona
                        ? $lider->persona->nombre.' '.$lider->persona->apellidos
                        : '-';
                }),
            Tables\Columns\TextColumn::make('ex_integrantes')
                ->label('Ex-integrantes')
                ->getStateUsing(fn (Grupo $record): string => ((int) ($record->ex_integrantes_count ?? $record->exIntegrantes()->count())).' ex-integrantes')
                ->badge()
                ->color(fn (Grupo $record): string => ((int) ($record->ex_integrantes_count ?? $record->exIntegrantes()->count())) === 0 ? 'gray' : 'warning')
                ->tooltip(fn (Grupo $record): string => $record->ex_integrantes_nombres ?: 'No hay ex-integrantes'),
            Tables\Columns\IconColumn::make('prestamos_no_terminados')
                ->label('Préstamos')
                ->getStateUsing(fn (Grupo $record): bool => ($record->prestamos_no_terminales_count ?? $record->prestamosNoTerminales()->count()) > 0)
                ->boolean()
                ->trueIcon('heroicon-o-lock-closed')
                ->falseIcon('heroicon-o-lock-open')
                ->trueColor('danger')
                ->falseColor('success')
                ->tooltip(fn (Grupo $record): string => ($record->prestamos_no_terminales_count ?? $record->prestamosNoTerminales()->count()) > 0
                    ? 'Grupo con préstamos no terminados: no se pueden modificar integrantes.'
                    : 'Grupo sin préstamos no terminados: se pueden modificar integrantes.'),
        ];

        if (self::userHasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            // Relationship-path sorting/searching is not supported by Filament
            // without an explicit join query; the asesor_id filter covers this
            // column instead (GGA, dominio grupo §5).
            $columns[] = Tables\Columns\TextColumn::make('asesor.persona.nombre')
                ->label('Asesor')
                ->formatStateUsing(fn (Grupo $record): string => $record->asesor?->persona
                    ? $record->asesor->persona->nombre.' '.$record->asesor->persona->apellidos
                    : '-');
        }

        return $table
            ->columns($columns)
            ->filters([
                Tables\Filters\SelectFilter::make('estado')
                    ->label('Estado del Grupo')
                    ->options(EstadoRegistro::class)
                    ->default(EstadoRegistro::Activo->value),
                Tables\Filters\SelectFilter::make('asesor_id')
                    ->label('Asesor')
                    ->options(fn (): array => self::asesorOptions())
                    ->visible(fn (): bool => self::userHasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square'),
                Tables\Actions\Action::make('activar')
                    ->label('Activar')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Grupo $record): bool => $record->estado === EstadoRegistro::Inactivo)
                    ->requiresConfirmation()
                    ->modalHeading('¿Activar grupo?')
                    ->modalSubmitActionLabel('Sí, activar')
                    ->form(fn (Grupo $record): array => self::activationForm($record))
                    ->action(function (Grupo $record, array $data): void {
                        Gate::authorize('update', $record);

                        try {
                            app(GrupoMembershipService::class)->activateGroup($record, $data['clientes'], $data['lider_grupal'], $data['fecha_ingreso']);
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->title('No se puede activar el grupo')->body($exception->getMessage())->send();

                            return;
                        }
                        Notification::make()->success()->title('Grupo activado')->send();
                    }),
                Tables\Actions\Action::make('inactivar')
                    ->label('Inactivar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Grupo $record): bool => $record->estado === EstadoRegistro::Activo)
                    ->requiresConfirmation()
                    ->modalHeading('¿Inactivar grupo?')
                    ->modalDescription('Se cerrarán las membresías actuales y el grupo quedará inactivo. El historial se conserva.')
                    ->modalSubmitActionLabel('Sí, inactivar')
                    ->action(function (Grupo $record): void {
                        Gate::authorize('update', $record);

                        try {
                            app(GrupoMembershipService::class)->retireGroup($record);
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
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('inactivar')
                        ->label('Inactivar seleccionados')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Inactivar Grupos Seleccionados')
                        ->modalSubmitActionLabel('Sí, inactivar')
                        ->action(function ($records): void {
                            // Authorize the whole batch before mutating: a
                            // denial must not leave earlier records retired.
                            foreach ($records as $record) {
                                Gate::authorize('update', $record);
                            }

                            $count = 0;
                            $blocked = 0;

                            foreach ($records as $record) {
                                try {
                                    if ($record->estado === EstadoRegistro::Activo && app(GrupoMembershipService::class)->retireGroup($record)) {
                                        $count++;
                                    }
                                } catch (DomainException) {
                                    $blocked++;
                                }
                            }

                            Notification::make()
                                ->success()
                                ->title($count > 0 ? 'Grupos inactivados' : 'Sin cambios')
                                ->body($count > 0
                                    ? "Se inactivaron {$count} grupos.".($blocked > 0 ? " {$blocked} no se pudieron inactivar por préstamos no terminados." : '')
                                    : 'Los grupos seleccionados ya estaban inactivos o tienen préstamos no terminados.')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('activarSeleccionados')
                        ->label('Activar seleccionados')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Activar Grupos Seleccionados')
                        ->modalSubmitActionLabel('Sí, activar')
                        ->form(function ($records): array {
                            $groups = $records->where('estado', EstadoRegistro::Inactivo)->values();

                            return [
                                Forms\Components\Repeater::make('grupos')
                                    ->label('Grupos a reactivar')
                                    ->schema([
                                        Forms\Components\Hidden::make('grupo_id')->required(),
                                        Forms\Components\Placeholder::make('nombre')
                                            ->label('Grupo')
                                            ->content(fn (Forms\Get $get): string => $groups->firstWhere('id', (int) $get('grupo_id'))?->nombre ?? ''),
                                        ...self::activationForm(fn (Forms\Get $get): ?Grupo => $groups->firstWhere('id', (int) $get('grupo_id'))),
                                    ])
                                    ->default($groups->map(fn (Grupo $group): array => ['grupo_id' => $group->id])->all())
                                    ->addable(false)->deletable(false)->reorderable(false)->minItems(1),
                            ];
                        })
                        ->action(function ($records, array $data): void {
                            foreach ($records as $record) {
                                Gate::authorize('update', $record);
                            }
                            $expected = $records->where('estado', EstadoRegistro::Inactivo)->modelKeys();
                            $submitted = array_map('intval', array_column($data['grupos'], 'grupo_id'));
                            sort($expected);
                            sort($submitted);
                            abort_unless($expected === $submitted, 403);

                            try {
                                app(GrupoMembershipService::class)->activateGroups(array_column($data['grupos'], null, 'grupo_id'));
                            } catch (DomainException $exception) {
                                Notification::make()->danger()->title('No se pudieron activar los grupos')->body($exception->getMessage())->send();

                                return;
                            }
                            Notification::make()->success()->title('Grupos activados')->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('cambiar_asesor')
                        ->label('Cambiar Asesor')
                        ->icon('heroicon-o-user')
                        ->visible(fn (): bool => self::userHasAnyRole(['super_admin', 'Jefe de creditos', 'Asesor']))
                        ->form([
                            Forms\Components\Select::make('asesor_id')
                                ->label('Nuevo Asesor')
                                ->options(fn (): array => self::asesorOptions())
                                ->rules([\Illuminate\Validation\Rule::exists('asesores', 'id')->where('estado', EstadoRegistro::Activo->value)])
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function ($records, array $data): void {
                            // Authorize the whole batch before mutating: a
                            // denial must not leave earlier records reassigned.
                            foreach ($records as $record) {
                                Gate::authorize('update', $record);
                            }

                            $count = 0;
                            $blocked = 0;

                            foreach ($records as $record) {
                                try {
                                    app(GrupoMembershipService::class)->changeAdvisor($record, (int) $data['asesor_id'], Filament::auth()->user());
                                    $count++;
                                } catch (DomainException) {
                                    $blocked++;
                                }
                            }

                            Notification::make()
                                ->success()
                                ->title($count > 0 ? 'Asesor actualizado' : 'Sin cambios')
                                ->body($count > 0
                                    ? "El asesor de {$count} grupos y de sus clientes fue actualizado.".($blocked > 0 ? " {$blocked} no se pudieron reasignar." : '')
                                    : 'Ningún grupo pudo ser reasignado.')
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return parent::getEloquentQuery()->whereRaw('1 = 0');
        }

        return parent::getEloquentQuery()
            ->visiblePorUsuario($user)
            // PRD grupos §8: the list screen must not run a query per row.
            ->with([
                'asesor.persona',
                'clientes.persona',
                'exIntegrantes.persona',
            ])
            ->withCount(['clientes', 'exIntegrantes', 'prestamosNoTerminales']);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGrupos::route('/'),
            'create' => Pages\CreateGrupo::route('/create'),
            'edit' => Pages\EditGrupo::route('/{record}/edit'),
        ];
    }

    public static function departureDateMinimum(mixed $groupId, array $clientIds): ?string
    {
        return GrupoCliente::query()->where('grupo_id', $groupId)->whereIn('cliente_id', $clientIds)
            ->whereNull('fecha_salida')->max('fecha_ingreso');
    }

    public static function activationForm(Grupo|Closure $group): array
    {
        $options = fn (Forms\Get $get): array => self::clienteOptions(($group instanceof Closure ? $group($get) : $group)?->asesor_id);

        return [
            Forms\Components\Select::make('clientes')
                ->label('Nuevos integrantes')->multiple()->searchable()->preload()->live()->required()->minItems(2)
                ->options($options),
            Forms\Components\Select::make('lider_grupal')
                ->label('Líder grupal')->required()
                ->options(fn (Forms\Get $get): array => array_intersect_key($options($get), array_flip((array) $get('clientes'))))
                ->rules([
                    fn (Forms\Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                        if (! in_array((string) $value, array_map('strval', (array) $get('clientes')), true)) {
                            $fail('El líder grupal debe ser uno de los integrantes seleccionados.');
                        }
                    },
                ]),
            Forms\Components\DatePicker::make('fecha_ingreso')->label('Fecha de ingreso')->default(now())->required(),
        ];
    }

    public static function asesorOptions(): array
    {
        return Asesor::query()
            ->where('estado', EstadoRegistro::Activo->value)
            ->with('persona')
            ->get()
            ->mapWithKeys(fn (Asesor $asesor): array => [
                $asesor->id => $asesor->persona
                    ? $asesor->persona->nombre.' '.$asesor->persona->apellidos
                    : 'Asesor #'.$asesor->id,
            ])
            ->all();
    }

    /**
     * Clients available to join a new group, scoped to the authenticated user.
     */
    public static function clienteOptions(mixed $asesorId = null): array
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return [];
        }

        if ($user->hasRole('Asesor')) {
            $asesorId = $user->asesor?->id;
        }

        if (blank($asesorId)) {
            return [];
        }

        return Cliente::query()
            ->visiblePorUsuario($user)
            ->where('asesor_id', $asesorId)
            ->where('estado', EstadoRegistro::Activo->value)
            ->whereDoesntHave('gruposActuales')
            ->with('persona')
            ->get()
            ->mapWithKeys(fn (Cliente $cliente): array => [$cliente->id => self::clienteLabel($cliente)])
            ->all();
    }

    public static function clienteLabel(Cliente $cliente): string
    {
        $nombre = $cliente->persona
            ? $cliente->persona->nombre.' '.$cliente->persona->apellidos
            : 'Cliente #'.$cliente->id;

        return $cliente->persona
            ? "{$nombre} (DNI: {$cliente->persona->dni})"
            : $nombre;
    }

    private static function userHasAnyRole(array $roles): bool
    {
        return Filament::auth()->user()?->hasAnyRole($roles) ?? false;
    }
}
