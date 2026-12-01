<?php

namespace App\Filament\Dashboard\Resources;

use App\Enums\EstadoMovimiento;
use App\Filament\Dashboard\Resources\MovimientoFinancieroResource\Pages;
use App\Models\MovimientoFinanciero;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only cash movements.
 *
 * Ingresos and egresos are written only by the services that own them
 * (for example PagoService registers a collection and its reversal), so this
 * screen never creates, edits or deletes a movement.
 */
class MovimientoFinancieroResource extends Resource
{
    protected static ?string $model = MovimientoFinanciero::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationLabel = 'Movimientos';

    protected static ?string $modelLabel = 'Movimiento financiero';

    protected static ?string $pluralModelLabel = 'Movimientos financieros';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('creadoPor'))
            ->columns([
                Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'ingreso' ? 'Ingreso' : 'Egreso')
                    ->color(fn (string $state): string => $state === 'ingreso' ? 'success' : 'danger')
                    ->sortable(),
                Tables\Columns\TextColumn::make('monto')
                    ->label('Monto')
                    ->money('PEN')
                    ->sortable(),
                Tables\Columns\TextColumn::make('fecha')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('concepto')
                    ->label('Concepto')
                    ->searchable()
                    ->limit(60),
                Tables\Columns\TextColumn::make('referencia')
                    ->label('Referencia')
                    ->getStateUsing(fn (MovimientoFinanciero $record): string => $record->referencia_tipo === null
                        ? '—'
                        : $record->referencia_tipo.' #'.$record->referencia_id),
                Tables\Columns\TextColumn::make('creadoPor.name')
                    ->label('Registrado por')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (EstadoMovimiento $state): string => ucfirst($state->value))
                    ->color(fn (EstadoMovimiento $state): string => $state === EstadoMovimiento::Registrado ? 'success' : 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options([
                        'ingreso' => 'Ingreso',
                        'egreso' => 'Egreso',
                    ]),
            ])
            ->defaultSort('fecha', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMovimientoFinanciero::route('/'),
        ];
    }
}
