<?php

namespace App\Filament\Dashboard\Resources;

use App\Enums\EstadoPrestamo;
use App\Filament\Dashboard\Resources\PrestamoResource\Pages;
use App\Models\Prestamo;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only loan list.
 *
 * Loan creation, approval, disbursement and signature are not implemented yet.
 * Until an approved workflow service exists, this resource only lists and shows
 * loans, so the panel never writes loans through Eloquent or calls removed
 * model methods.
 */
class PrestamoResource extends Resource
{
    protected static ?string $model = Prestamo::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Préstamos';

    protected static ?string $modelLabel = 'Préstamo';

    protected static ?string $pluralModelLabel = 'Préstamos';

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Solicitud')
                ->schema([
                    Infolists\Components\TextEntry::make('productoFinanciero.nombre')
                        ->label('Producto'),
                    Infolists\Components\TextEntry::make('tipo')
                        ->label('Tipo')
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'grupal' => 'Grupal',
                            'individual' => 'Individual',
                            default => $state,
                        }),
                    Infolists\Components\TextEntry::make('grupo.nombre')
                        ->label('Grupo')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('cliente.persona.nombre')
                        ->label('Cliente')
                        ->formatStateUsing(fn (Prestamo $record): string => self::ownerName($record)),
                    Infolists\Components\TextEntry::make('asesor.persona.nombre')
                        ->label('Asesor')
                        ->formatStateUsing(fn (Prestamo $record): string => self::asesorName($record)),
                    Infolists\Components\TextEntry::make('estado')
                        ->label('Estado')
                        ->badge()
                        ->formatStateUsing(fn (EstadoPrestamo $state): string => $state->label())
                        ->color(fn (EstadoPrestamo $state): string => self::estadoColor($state)),
                ])->columns(2),
            Infolists\Components\Section::make('Montos y condiciones')
                ->schema([
                    Infolists\Components\TextEntry::make('monto_solicitado')
                        ->label('Monto solicitado')
                        ->money('PEN'),
                    Infolists\Components\TextEntry::make('monto_aprobado')
                        ->label('Monto aprobado')
                        ->money('PEN')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('monto_final')
                        ->label('Monto final')
                        ->money('PEN')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('tasa_interes')
                        ->label('Tasa de interés (%)'),
                    Infolists\Components\TextEntry::make('tasa_mora')
                        ->label('Tasa de mora (%)'),
                    Infolists\Components\TextEntry::make('frecuencia_pago')
                        ->label('Frecuencia de pago'),
                    Infolists\Components\TextEntry::make('numero_cuotas')
                        ->label('Número de cuotas'),
                ])->columns(2),
            Infolists\Components\Section::make('Fechas')
                ->schema([
                    Infolists\Components\TextEntry::make('fecha_solicitud')
                        ->label('Solicitud')
                        ->date('d/m/Y'),
                    Infolists\Components\TextEntry::make('fecha_aprobacion')
                        ->label('Aprobación')
                        ->date('d/m/Y')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('fecha_firma')
                        ->label('Firma')
                        ->date('d/m/Y')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('fecha_desembolso')
                        ->label('Desembolso')
                        ->date('d/m/Y')
                        ->placeholder('—'),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'grupo',
                'cliente.persona',
                'asesor.persona',
                'productoFinanciero',
            ]))
            ->columns([
                Tables\Columns\TextColumn::make('deudor')
                    ->label('Deudor')
                    ->getStateUsing(fn (Prestamo $record): string => self::ownerName($record)),
                Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'grupal' => 'Grupal',
                        'individual' => 'Individual',
                        default => $state,
                    })
                    ->badge()
                    ->color(fn (string $state): string => $state === 'grupal' ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('productoFinanciero.nombre')
                    ->label('Producto')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('monto_solicitado')
                    ->label('Solicitado')
                    ->money('PEN')
                    ->sortable(),
                Tables\Columns\TextColumn::make('monto_aprobado')
                    ->label('Aprobado')
                    ->money('PEN')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('monto_final')
                    ->label('Final')
                    ->money('PEN')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (EstadoPrestamo $state): string => $state->label())
                    ->color(fn (EstadoPrestamo $state): string => self::estadoColor($state))
                    ->sortable(),
                Tables\Columns\TextColumn::make('fecha_solicitud')
                    ->label('Solicitud')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('asesor.persona.nombre')
                    ->label('Asesor')
                    ->formatStateUsing(fn (Prestamo $record): string => self::asesorName($record))
                    ->visible(fn (): bool => self::userHasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(self::estadoOptions()),
                Tables\Filters\SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options([
                        'grupal' => 'Grupal',
                        'individual' => 'Individual',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('Ver')
                    ->icon('heroicon-o-eye'),
                Tables\Actions\Action::make('contrato')
                    ->label('Contrato')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(fn (Prestamo $record): string => route('contratos.prestamos.imprimir', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Prestamo $record): bool => $record->estado === EstadoPrestamo::Aprobado),
            ])
            ->defaultSort('fecha_solicitud', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Filament::auth()->user();

        return $user instanceof User
            ? $query->visiblePorUsuario($user)
            : $query->whereRaw('1 = 0');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPrestamo::route('/'),
            'view' => Pages\ViewPrestamo::route('/{record}'),
        ];
    }

    public static function ownerName(Prestamo $prestamo): string
    {
        if ($prestamo->grupo !== null) {
            return $prestamo->grupo->nombre;
        }

        $persona = $prestamo->cliente?->persona;

        return $persona
            ? trim($persona->nombre.' '.$persona->apellidos)
            : 'Préstamo #'.$prestamo->id;
    }

    public static function asesorName(Prestamo $prestamo): string
    {
        $persona = $prestamo->asesor?->persona;

        return $persona
            ? trim($persona->nombre.' '.$persona->apellidos)
            : '—';
    }

    public static function estadoColor(EstadoPrestamo $estado): string
    {
        return match ($estado) {
            EstadoPrestamo::Pendiente, EstadoPrestamo::Observado => 'warning',
            EstadoPrestamo::Aprobado, EstadoPrestamo::Firmado => 'info',
            EstadoPrestamo::Activo => 'success',
            EstadoPrestamo::Finalizado => 'primary',
            EstadoPrestamo::Rechazado, EstadoPrestamo::Cancelado => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function estadoOptions(): array
    {
        return collect(EstadoPrestamo::cases())
            ->mapWithKeys(fn (EstadoPrestamo $estado): array => [$estado->value => $estado->label()])
            ->all();
    }

    private static function userHasAnyRole(array $roles): bool
    {
        return Filament::auth()->user()?->hasAnyRole($roles) ?? false;
    }
}
