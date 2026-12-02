<?php

namespace App\Filament\Dashboard\Resources;

use App\Aplicacion\Cartera\AsesorCarteraQuery;
use App\Aplicacion\Cartera\AsesorService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\AsesorResource\Pages;
use App\Models\Asesor;
use App\Models\Persona;
use App\Models\User;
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

class AsesorResource extends Resource
{
    protected static ?string $model = Asesor::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-plus';

    public static function getModelLabel(): string
    {
        return 'Asesor';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Asesores';
    }

    /**
     * The list and every record route share the row-level scope: an advisor
     * resolves only their own row, so another record answers 404.
     */
    public static function getEloquentQuery(): Builder
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return parent::getEloquentQuery()->whereRaw('1 = 0');
        }

        return app(AsesorCarteraQuery::class)->for($user);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Tabs::make('DatosAsesor')
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('Información Personal')
                            ->icon('heroicon-o-user')
                            ->schema([
                                Forms\Components\Group::make([
                                    Forms\Components\TextInput::make('persona.dni')
                                        ->label('DNI')
                                        ->required()
                                        ->maxLength(8)
                                        ->minLength(8)
                                        ->rule('regex:/^[0-9]{8}$/')
                                        ->prefixIcon('heroicon-o-identification')
                                        ->unique(Persona::class, 'dni', ignorable: fn (?Asesor $record) => $record?->persona)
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
                                        ->unique(Persona::class, 'correo', ignorable: fn (?Asesor $record) => $record?->persona),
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
                            ]),
                        Forms\Components\Tabs\Tab::make('Datos de Usuario')
                            ->icon('heroicon-o-cog-6-tooth')
                            ->schema([
                                Forms\Components\Group::make([
                                    Forms\Components\TextInput::make('user.name')
                                        ->label('Nombre de Usuario')
                                        ->required()
                                        ->maxLength(255)
                                        ->prefixIcon('heroicon-o-user')
                                        ->disabledOn('edit'),
                                    Forms\Components\TextInput::make('user.email')
                                        ->label('Correo')
                                        ->email()
                                        ->required()
                                        ->maxLength(255)
                                        ->prefixIcon('heroicon-o-envelope')
                                        ->unique(User::class, 'email', ignorable: fn (?Asesor $record) => $record?->user),
                                    Forms\Components\TextInput::make('user.password')
                                        ->label('Nueva contraseña')
                                        ->helperText('Solo para restablecer. Si se fija, el asesor deberá cambiarla al entrar. En el alta la contraseña inicial es el DNI.')
                                        ->password()
                                        ->prefixIcon('heroicon-o-lock-closed')
                                        ->hiddenOn('create')
                                        ->dehydrated(fn (?string $state): bool => filled($state)),
                                ])->columns(2),
                            ]),
                        Forms\Components\Tabs\Tab::make('Datos del Asesor')
                            ->icon('heroicon-o-clipboard-document')
                            ->schema([
                                Forms\Components\TextInput::make('codigo_asesor')
                                    ->label('Código Asesor')
                                    ->maxLength(20)
                                    ->prefixIcon('heroicon-o-tag')
                                    ->unique(Asesor::class, 'codigo_asesor', ignorable: fn (?Asesor $record) => $record),
                                Forms\Components\DatePicker::make('fecha_ingreso')
                                    ->label('Fecha de Ingreso')
                                    ->required()
                                    ->default(now())
                                    ->prefixIcon('heroicon-o-clock'),
                                Forms\Components\Select::make('estado')
                                    ->label('Estado')
                                    ->options(EstadoRegistro::class)
                                    ->default(EstadoRegistro::Activo)
                                    ->prefixIcon('heroicon-o-check-circle')
                                    ->disabled()
                                    ->dehydrated(),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('codigo_asesor')
                    ->label('Código')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('persona.nombre')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('persona.apellidos')
                    ->label('Apellidos')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('grupos_count')
                    ->label('Grupos')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('integrantes_count')
                    ->label('Integrantes')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (EstadoRegistro $state): string => $state->label())
                    ->color(fn (EstadoRegistro $state): string => $state->isActive() ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('fecha_ingreso')
                    ->label('Fecha de Ingreso')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(EstadoRegistro::class)
                    ->default(EstadoRegistro::Activo->value),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square'),
                Tables\Actions\Action::make('activar')
                    ->label('Activar')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Asesor $record): bool => $record->estado === EstadoRegistro::Inactivo)
                    ->requiresConfirmation()
                    ->modalHeading('Activar Asesor')
                    ->modalDescription('¿Estás seguro de que quieres activar este asesor? Se reactivará su acceso al sistema.')
                    ->modalSubmitActionLabel('Sí, activar')
                    ->action(function (Asesor $record): void {
                        Gate::authorize('update', $record);

                        app(AsesorService::class)->setActive($record, true, assignRole: true);

                        Notification::make()
                            ->success()
                            ->title('Asesor activado')
                            ->body('El asesor ha sido activado correctamente.')
                            ->send();
                    }),
                Tables\Actions\Action::make('retirar')
                    ->label('Inactivar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Asesor $record): bool => $record->estado === EstadoRegistro::Activo)
                    ->requiresConfirmation()
                    ->modalHeading('Inactivar Asesor')
                    ->modalDescription('El asesor quedará inactivo y su información se mantendrá en el sistema.')
                    ->modalSubmitActionLabel('Sí, inactivar')
                    ->action(function (Asesor $record): void {
                        Gate::authorize('update', $record);

                        try {
                            app(AsesorService::class)->setActive($record, false);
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
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('inactivar')
                        ->label('Inactivar seleccionados')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Inactivar Asesores Seleccionados')
                        ->modalSubmitActionLabel('Sí, inactivar')
                        ->action(function ($records): void {
                            $count = 0;

                            foreach ($records as $record) {
                                Gate::authorize('update', $record);

                                if ($record->estado !== EstadoRegistro::Activo) {
                                    continue;
                                }

                                try {
                                    app(AsesorService::class)->setActive($record, false);
                                } catch (DomainException) {
                                    continue;
                                }
                                $count++;
                            }

                            Notification::make()
                                ->success()
                                ->title($count > 0 ? 'Asesores inactivados' : 'Sin cambios')
                                ->body($count > 0
                                    ? "Se inactivaron {$count} asesores."
                                    : 'Los asesores seleccionados ya estaban inactivos o conservan grupos asignados.')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('activarSeleccionados')
                        ->label('Activar seleccionados')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Activar Asesores Seleccionados')
                        ->modalSubmitActionLabel('Sí, activar')
                        ->action(function ($records): void {
                            $count = 0;

                            foreach ($records as $record) {
                                Gate::authorize('update', $record);

                                if ($record->estado !== EstadoRegistro::Inactivo) {
                                    continue;
                                }

                                app(AsesorService::class)->setActive($record, true, assignRole: true);
                                $count++;
                            }

                            Notification::make()
                                ->success()
                                ->title($count > 0 ? 'Asesores activados' : 'Sin cambios')
                                ->body($count > 0
                                    ? "Se activaron {$count} asesores."
                                    : 'Los asesores seleccionados ya estaban activos.')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAsesors::route('/'),
            'create' => Pages\CreateAsesor::route('/create'),
            'edit' => Pages\EditAsesor::route('/{record}/edit'),
        ];
    }
}
