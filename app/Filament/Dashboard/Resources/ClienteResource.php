<?php

namespace App\Filament\Dashboard\Resources;

use App\Aplicacion\Cartera\ClienteService;
use App\Aplicacion\Credito\CreditoService;
use App\Enums\Elegibilidad;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\ClienteResource\Pages;
use App\Filament\Widgets\ClienteStatsWidget;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Persona;
use DomainException;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ClienteResource extends Resource
{
    protected static ?string $model = Cliente::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-plus';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Tabs::make('Cliente')
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('Información Personal')
                            ->icon('heroicon-o-user')
                            ->schema([
                                Forms\Components\TextInput::make('persona.dni')
                                    ->label('DNI')
                                    ->required()
                                    ->maxLength(8)
                                    ->minLength(8)
                                    ->rule('regex:/^[0-9]{8}$/')
                                    ->prefixIcon('heroicon-o-identification')
                                    ->unique(Persona::class, 'dni', ignorable: fn (?Cliente $record) => $record?->persona)
                                    ->disabledOn('edit'),
                                Forms\Components\TextInput::make('persona.nombre')
                                    ->label('Nombre')
                                    ->required()
                                    ->maxLength(100)
                                    ->rule('regex:/^[\pL\s]+$/u')
                                    ->prefixIcon('heroicon-o-user')
                                    ->disabledOn('edit'),
                                Forms\Components\TextInput::make('persona.apellidos')
                                    ->label('Apellidos')
                                    ->required()
                                    ->maxLength(150)
                                    ->rule('regex:/^[\pL\s]+$/u')
                                    ->prefixIcon('heroicon-o-user')
                                    ->disabledOn('edit'),
                                Forms\Components\Select::make('persona.sexo')
                                    ->label('Sexo')
                                    ->required()
                                    ->options([
                                        'Femenino' => 'Femenino',
                                        'Masculino' => 'Masculino',
                                    ])
                                    ->native(false)
                                    ->disabledOn('edit'),
                                Forms\Components\DatePicker::make('persona.fecha_nacimiento')
                                    ->label('Fecha de Nacimiento')
                                    ->required()
                                    ->prefixIcon('heroicon-o-calendar')
                                    ->disabledOn('edit'),
                                Forms\Components\TextInput::make('persona.celular')
                                    ->label('Celular')
                                    ->required()
                                    ->maxLength(9)
                                    ->minLength(9)
                                    ->rule('regex:/^[0-9]{9}$/')
                                    ->prefixIcon('heroicon-o-phone'),
                                Forms\Components\TextInput::make('persona.correo')
                                    ->label('Correo Electrónico')
                                    ->email()
                                    ->required()
                                    ->maxLength(150)
                                    ->prefixIcon('heroicon-o-envelope')
                                    ->unique(Persona::class, 'correo', ignorable: fn (?Cliente $record) => $record?->persona),
                                Forms\Components\TextInput::make('persona.direccion')
                                    ->label('Dirección')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon('heroicon-o-map-pin'),
                                Forms\Components\Select::make('persona.distrito')
                                    ->label('Distrito')
                                    ->required()
                                    ->options([
                                        'Sullana' => 'Sullana',
                                        'Bellavista' => 'Bellavista',
                                        'Ignacio Escudero' => 'Ignacio Escudero',
                                        'Querecotillo' => 'Querecotillo',
                                        'Marcavelica' => 'Marcavelica',
                                        'Salitral' => 'Salitral',
                                        'Lancones' => 'Lancones',
                                        'Miguel Checa' => 'Miguel Checa',
                                    ])
                                    ->native(false),
                                Forms\Components\Select::make('persona.estado_civil')
                                    ->label('Estado Civil')
                                    ->required()
                                    ->options([
                                        'Soltero' => 'Soltero',
                                        'Casado' => 'Casado',
                                        'Divorciado' => 'Divorciado',
                                        'Viudo' => 'Viudo',
                                    ])
                                    ->native(false),
                            ])->columns(2),
                        Forms\Components\Tabs\Tab::make('Información Cliente')
                            ->icon('heroicon-o-clipboard-document')
                            ->schema([
                                Forms\Components\TextInput::make('infocorp')
                                    ->label('Infocorp')
                                    ->required()
                                    ->maxLength(50)
                                    ->prefixIcon('heroicon-o-document-magnifying-glass'),
                                Forms\Components\TextInput::make('ciclo')
                                    ->label('Ciclo')
                                    ->required()
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxLength(50)
                                    ->prefixIcon('heroicon-o-arrow-path-rounded-square'),
                                Forms\Components\Select::make('condicion_vivienda')
                                    ->label('Condición de Vivienda')
                                    ->options([
                                        'Propia' => 'Propia',
                                        'Alquilada' => 'Alquilada',
                                        'Familiar' => 'Familiar',
                                    ])
                                    ->native(false)
                                    ->searchable()
                                    ->required()
                                    ->prefixIcon('heroicon-o-home-modern'),
                                Forms\Components\TextInput::make('actividad')
                                    ->label('Actividad')
                                    ->required()
                                    ->maxLength(100)
                                    ->prefixIcon('heroicon-o-briefcase'),
                                Forms\Components\Select::make('condicion_personal')
                                    ->label('Condición Personal')
                                    ->options([
                                        'Capacitado' => 'Capacitado',
                                        'Iletrado' => 'Iletrado',
                                        'PEP' => 'PEP',
                                    ])
                                    ->native(false)
                                    ->searchable()
                                    ->required()
                                    ->prefixIcon('heroicon-o-user-circle'),
                                Forms\Components\Select::make('asesor_id')
                                    ->label('Asesor responsable')
                                    ->options(fn (): array => self::asesorOptions())
                                    ->searchable()
                                    ->preload()
                                    ->exists(table: Asesor::class, column: 'id', modifyRuleUsing: fn (\Illuminate\Validation\Rules\Exists $rule) => $rule->where('estado', EstadoRegistro::Activo->value))
                                    ->required(fn (): bool => self::userHasAnyRole(['super_admin', 'Jefe de creditos']))
                                    ->visible(fn (string $operation): bool => self::userHasAnyRole(['super_admin', 'Jefe de creditos'])
                                        || ($operation === 'edit' && self::userHasAnyRole(['Asesor'])))
                                    ->helperText('Seleccione el asesor responsable para este cliente.')
                                    ->prefixIcon('heroicon-o-user-group'),
                            ])->columns(2),
                        Forms\Components\Tabs\Tab::make('Crédito')
                            ->icon('heroicon-o-banknotes')
                            ->schema([
                                Forms\Components\Placeholder::make('estado_cartera')
                                    ->label('Estado en cartera')
                                    ->content(fn (?Cliente $record): string => $record?->estado->label() ?? '—'),
                                Forms\Components\Placeholder::make('elegibilidad')
                                    ->label('Elegibilidad')
                                    ->content(fn (?Cliente $record): string => $record?->elegibilidad->label() ?? '—'),
                                Forms\Components\Placeholder::make('ciclo')
                                    ->label('Ciclo')
                                    ->content(fn (?Cliente $record): string => $record ? (string) $record->ciclo : '—'),
                                Forms\Components\Placeholder::make('tramo_activo')
                                    ->label('Tramo activo')
                                    ->content(function (?Cliente $record): string {
                                        if ($record === null) {
                                            return '—';
                                        }

                                        try {
                                            $tramo = app(CreditoService::class)->tramoActivo($record->ciclo);

                                            return "S/ {$tramo->monto_min} – S/ {$tramo->monto_max}";
                                        } catch (DomainException) {
                                            return "Sin tramo activo para el ciclo {$record->ciclo}. La solicitud está bloqueada.";
                                        }
                                    }),
                                Forms\Components\Placeholder::make('motivo_elegibilidad')
                                    ->label('Motivo del último cambio')
                                    ->content(fn (?Cliente $record): string => $record?->motivo_no_apto ?: '—'),
                                Forms\Components\Select::make('montos_del_tramo')
                                    ->label('Montos disponibles del tramo')
                                    ->options(function (?Cliente $record): array {
                                        if ($record === null) {
                                            return [];
                                        }

                                        try {
                                            return collect(app(CreditoService::class)->montosDisponibles($record))
                                                ->mapWithKeys(fn (string $monto): array => [$monto => "S/ {$monto}"])
                                                ->all();
                                        } catch (DomainException) {
                                            return [];
                                        }
                                    })
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->helperText('El combo de la solicitud usa estos montos, generados desde el tramo activo.'),
                            ])->columns(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $columns = [
            // Personal data (DNI, celular, correo) stays in the record page only,
            // never in listings (PRD cartera §8, dominio §7).
            Tables\Columns\TextColumn::make('persona.nombre')
                ->label('Nombre')
                ->sortable()
                ->searchable(),
            Tables\Columns\TextColumn::make('persona.apellidos')
                ->label('Apellidos')
                ->sortable()
                ->searchable(),
            Tables\Columns\TextColumn::make('infocorp')
                ->label('Infocorp'),
            Tables\Columns\TextColumn::make('ciclo')
                ->label('Ciclo'),
            Tables\Columns\TextColumn::make('condicion_vivienda')
                ->label('Condición de Vivienda'),
            Tables\Columns\TextColumn::make('actividad')
                ->label('Actividad'),
            Tables\Columns\TextColumn::make('condicion_personal')
                ->label('Condición Personal'),
            Tables\Columns\TextColumn::make('estado')
                ->label('Estado')
                ->badge()
                ->formatStateUsing(fn (EstadoRegistro $state): string => $state->label())
                ->color(fn (EstadoRegistro $state): string => $state->isActive() ? 'success' : 'danger'),
            Tables\Columns\TextColumn::make('grupos_actuales')
                ->label('Grupos Pertenecientes')
                ->getStateUsing(fn (Cliente $record): string => $record->gruposActuales()->pluck('nombre')->implode(' - ') ?: '-'),
        ];

        if (self::userHasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            $columns[] = Tables\Columns\TextColumn::make('asesor.persona.nombre')
                ->label('Asesor')
                ->formatStateUsing(fn (Cliente $record): string => $record->asesor
                    ? $record->asesor->persona->nombre.' '.$record->asesor->persona->apellidos
                    : '-')
                ->sortable()
                ->searchable();
        }

        return $table
            ->columns($columns)
            ->filters([
                Tables\Filters\SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(EstadoRegistro::class)
                    ->default(EstadoRegistro::Activo->value),
                Tables\Filters\SelectFilter::make('asesor_id')
                    ->label('Nombre de Asesor')
                    ->options(fn (): array => self::asesorOptions())
                    ->visible(fn (): bool => self::userHasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])),
                Tables\Filters\SelectFilter::make('grupo')
                    ->label('Grupo')
                    ->options([
                        'con_grupo' => 'Con grupo',
                        'sin_grupo' => 'Sin grupo',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'con_grupo' => $query->whereHas('gruposActuales', fn (Builder $grupos): Builder => $grupos
                                ->where('grupos.estado', EstadoRegistro::Activo->value)),
                            'sin_grupo' => $query->whereDoesntHave('gruposActuales', fn (Builder $grupos): Builder => $grupos
                                ->where('grupos.estado', EstadoRegistro::Activo->value)),
                            default => $query,
                        };
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square'),
                Tables\Actions\Action::make('cambiarElegibilidad')
                    ->label('Cambiar elegibilidad')
                    ->icon('heroicon-o-shield-check')
                    ->color('warning')
                    ->visible(fn (Cliente $record): bool => Gate::forUser(Filament::auth()->user())->allows('cambiarElegibilidad', $record))
                    ->form([
                        Forms\Components\Select::make('elegibilidad')
                            ->label('Nueva elegibilidad')
                            ->options(Elegibilidad::class)
                            ->required(),
                        Forms\Components\Textarea::make('motivo')
                            ->label('Motivo de la decisión')
                            ->required()
                            ->maxLength(255)
                            ->rows(2),
                    ])
                    ->action(function (Cliente $record, array $data): void {
                        Gate::authorize('cambiarElegibilidad', $record);

                        try {
                            app(CreditoService::class)->cambiarElegibilidad(
                                $record,
                                Elegibilidad::from($data['elegibilidad']),
                                $data['motivo'],
                                Filament::auth()->user(),
                            );
                        } catch (DomainException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo cambiar la elegibilidad')
                                ->body($exception->getMessage())
                                ->send();
                        }
                    }),
                Tables\Actions\Action::make('activar')
                    ->label('Activar')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Cliente $record): bool => $record->estado === EstadoRegistro::Inactivo && Gate::forUser(Filament::auth()->user())->allows('update', $record))
                    ->requiresConfirmation()
                    ->modalHeading('¿Activar cliente?')
                    ->modalDescription('¿Estás seguro de que quieres activar este cliente?')
                    ->modalSubmitActionLabel('Sí, activar')
                    ->modalCancelActionLabel('No, cancelar')
                    ->action(function (Cliente $record): void {
                        Gate::authorize('update', $record);

                        $record->update([
                            'estado' => EstadoRegistro::Activo,
                            'motivo_retiro' => null,
                        ]);
                    }),
                Tables\Actions\Action::make('inactivar')
                    ->label('Inactivar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Cliente $record): bool => $record->estado === EstadoRegistro::Activo && Gate::forUser(Filament::auth()->user())->allows('update', $record))
                    ->form([
                        Forms\Components\Textarea::make('motivo')
                            ->label('Motivo del retiro')
                            ->required()
                            ->maxLength(255)
                            ->rows(2),
                    ])
                    ->modalHeading('¿Inactivar cliente?')
                    ->modalDescription('El cliente quedará inactivo, dejará de aparecer en selectores nuevos y su historial se mantendrá en el sistema.')
                    ->modalSubmitActionLabel('Sí, inactivar')
                    ->modalCancelActionLabel('No, cancelar')
                    ->action(function (Cliente $record, array $data): void {
                        Gate::authorize('update', $record);

                        try {
                            app(ClienteService::class)->retirar($record, $data['motivo']);
                        } catch (DomainException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo inactivar el cliente')
                                ->body($exception->getMessage())
                                ->send();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('inactivar')
                        ->label('Inactivar seleccionados')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->form([
                            Forms\Components\Textarea::make('motivo')
                                ->label('Motivo del retiro')
                                ->required()
                                ->maxLength(255)
                                ->rows(2),
                        ])
                        ->modalHeading('Inactivar Clientes Seleccionados')
                        ->modalSubmitActionLabel('Sí, inactivar')
                        ->action(function (Collection $records, array $data): void {
                            $retired = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                Gate::authorize('update', $record);

                                try {
                                    app(ClienteService::class)->retirar($record, $data['motivo']);
                                    $retired++;
                                } catch (DomainException) {
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->{$retired > 0 ? 'success' : 'warning'}()
                                ->title($retired > 0 ? 'Clientes inactivados' : 'Sin cambios')
                                ->body($skipped > 0 ? "{$skipped} cliente(s) no se pudieron inactivar (préstamo o membresía vigente)." : null)
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('activar')
                        ->label('Activar seleccionados')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->modalHeading('Activar Clientes Seleccionados')
                        ->modalSubmitActionLabel('Sí, activar')
                        ->action(function (Collection $records): void {
                            $count = 0;

                            foreach ($records as $record) {
                                Gate::authorize('update', $record);

                                if ($record->estado !== EstadoRegistro::Inactivo) {
                                    continue;
                                }

                                $record->update([
                                    'estado' => EstadoRegistro::Activo,
                                    'motivo_retiro' => null,
                                ]);
                                $count++;
                            }

                            Notification::make()
                                ->success()
                                ->title($count > 0 ? 'Clientes activados' : 'Sin cambios')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return parent::getEloquentQuery()->whereRaw('1 = 0');
        }

        return parent::getEloquentQuery()->visiblePorUsuario($user);
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->persona
            ? trim($record->persona->nombre.' '.$record->persona->apellidos)
            : 'Cliente #'.$record->getKey();
    }

    public static function getWidgets(): array
    {
        return [
            ClienteStatsWidget::class,
        ];
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClientes::route('/'),
            'create' => Pages\CreateCliente::route('/create'),
            'edit' => Pages\EditCliente::route('/{record}/edit'),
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

    private static function userHasAnyRole(array $roles): bool
    {
        return Filament::auth()->user()?->hasAnyRole($roles) ?? false;
    }
}
