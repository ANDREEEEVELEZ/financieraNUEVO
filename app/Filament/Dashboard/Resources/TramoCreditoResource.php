<?php

namespace App\Filament\Dashboard\Resources;

use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\TramoCreditoResource\Pages;
use App\Models\TramoCredito;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class TramoCreditoResource extends Resource
{
    protected static ?string $model = TramoCredito::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Tramos de crédito';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('ciclo')
                    ->label('Ciclo')
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('monto_min')
                    ->label('Monto mínimo')
                    ->required()
                    ->numeric()
                    ->step('0.01')
                    ->minValue(0.01),
                Forms\Components\TextInput::make('monto_max')
                    ->label('Monto máximo')
                    ->required()
                    ->numeric()
                    ->step('0.01')
                    ->gte('monto_min'),
                Forms\Components\TextInput::make('plazo_min_cuotas')
                    ->label('Plazo mínimo (cuotas)')
                    ->numeric()
                    ->minValue(1),
                Forms\Components\TextInput::make('plazo_max_cuotas')
                    ->label('Plazo máximo (cuotas)')
                    ->numeric()
                    ->minValue(1)
                    ->gte('plazo_min_cuotas'),
                Forms\Components\TextInput::make('max_atraso_cuota_dias')
                    ->label('Atraso máximo por cuota (días)')
                    ->required()
                    ->numeric()
                    ->minValue(0),
                Forms\Components\TextInput::make('max_atraso_total_dias')
                    ->label('Atraso máximo total (días)')
                    ->required()
                    ->numeric()
                    ->minValue(0),
                Forms\Components\Toggle::make('requiere_pago_integro')
                    ->label('Requiere pago íntegro'),
                Forms\Components\Select::make('estado')
                    ->label('Estado')
                    ->options(EstadoRegistro::class)
                    ->default(EstadoRegistro::Activo->value)
                    ->required(),
            ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ciclo')
                    ->label('Ciclo')
                    ->sortable(),
                Tables\Columns\TextColumn::make('monto_min')
                    ->label('Mínimo')
                    ->money('PEN'),
                Tables\Columns\TextColumn::make('monto_max')
                    ->label('Máximo')
                    ->money('PEN'),
                Tables\Columns\TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (EstadoRegistro $state): string => $state->label())
                    ->color(fn (EstadoRegistro $state): string => $state->isActive() ? 'success' : 'danger'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('inactivar')
                    ->label('Inactivar')
                    ->color('danger')
                    ->visible(fn (TramoCredito $record): bool => $record->estado === EstadoRegistro::Activo && Gate::allows('update', $record))
                    ->requiresConfirmation()
                    ->action(function (TramoCredito $record): void {
                        Gate::authorize('update', $record);
                        $record->delete();
                    }),
                Tables\Actions\Action::make('activar')
                    ->label('Activar')
                    ->color('success')
                    ->visible(fn (TramoCredito $record): bool => $record->estado === EstadoRegistro::Inactivo && Gate::allows('update', $record))
                    ->requiresConfirmation()
                    ->action(function (TramoCredito $record): void {
                        Gate::authorize('update', $record);
                        $record->update(['estado' => EstadoRegistro::Activo]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTramoCreditos::route('/'),
            'create' => Pages\CreateTramoCredito::route('/create'),
            'edit' => Pages\EditTramoCredito::route('/{record}/edit'),
        ];
    }
}
