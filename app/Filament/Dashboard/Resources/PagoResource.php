<?php

namespace App\Filament\Dashboard\Resources;

use App\Enums\EstadoCuota;
use App\Enums\EstadoPago;
use App\Enums\EstadoPrestamo;
use App\Filament\Dashboard\Resources\PagoResource\Pages;
use App\Models\CuotaIndividual;
use App\Models\Pago;
use App\Models\Prestamo;
use App\Models\User;
use App\Services\PagoService;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Payment list and collection form.
 *
 * Every write goes through PagoService::registrar() or PagoService::anular();
 * this resource never calls Pago::create() or Detail writes directly.
 */
class PagoResource extends Resource
{
    protected static ?string $model = Pago::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationLabel = 'Pagos';

    protected static ?string $modelLabel = 'Pago';

    protected static ?string $pluralModelLabel = 'Pagos';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Cobro')
                ->schema([
                    Forms\Components\Select::make('prestamo_id')
                        ->label('Préstamo')
                        ->options(fn (): array => self::prestamoOptions())
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Forms\Set $set) => $set('detalles', []))
                        ->helperText('Solo se muestran préstamos activos de tu cartera.'),
                    Forms\Components\TextInput::make('monto')
                        ->label('Monto recibido')
                        ->prefix('S/')
                        ->numeric()
                        ->step('0.01')
                        ->required()
                        ->rules(self::moneyRules())
                        ->validationMessages(self::moneyMessages()),
                    Forms\Components\Select::make('metodo')
                        ->label('Método')
                        ->options([
                            'efectivo' => 'Efectivo',
                            'transferencia' => 'Transferencia',
                        ])
                        ->default('efectivo')
                        ->required(),
                    Forms\Components\TextInput::make('codigo_operacion')
                        ->label('Código de operación')
                        ->maxLength(50)
                        ->helperText('Opcional. No se puede repetir dentro del mismo préstamo.'),
                ])->columns(2),
            Forms\Components\Section::make('Distribución por cuota')
                ->description('La suma de capital, interés y mora debe ser igual al monto recibido.')
                ->schema([
                    Forms\Components\Repeater::make('detalles')
                        ->label('Cuotas')
                        ->schema([
                            Forms\Components\Select::make('cuota_individual_id')
                                ->label('Cuota')
                                ->options(fn (Get $get): array => self::cuotaOptions($get('../../prestamo_id')))
                                ->searchable()
                                ->required(),
                            Forms\Components\TextInput::make('monto_capital')
                                ->label('Capital')
                                ->prefix('S/')
                                ->numeric()
                                ->step('0.01')
                                ->default('0.00')
                                ->required()
                                ->rules(self::moneyRules())
                                ->validationMessages(self::moneyMessages()),
                            Forms\Components\TextInput::make('monto_interes')
                                ->label('Interés')
                                ->prefix('S/')
                                ->numeric()
                                ->step('0.01')
                                ->default('0.00')
                                ->required()
                                ->rules(self::moneyRules())
                                ->validationMessages(self::moneyMessages()),
                            Forms\Components\TextInput::make('monto_mora')
                                ->label('Mora')
                                ->prefix('S/')
                                ->numeric()
                                ->step('0.01')
                                ->default('0.00')
                                ->required()
                                ->rules(self::moneyRules())
                                ->validationMessages(self::moneyMessages()),
                        ])
                        ->columns(4)
                        ->minItems(1)
                        ->required()
                        ->addActionLabel('Agregar cuota'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'prestamo.grupo',
                'prestamo.cliente.persona',
                'registradoPor',
            ]))
            ->columns([
                Tables\Columns\TextColumn::make('prestamo')
                    ->label('Préstamo')
                    ->getStateUsing(fn (Pago $record): string => self::prestamoLabel($record->prestamo)),
                Tables\Columns\TextColumn::make('monto')
                    ->label('Monto')
                    ->money('PEN')
                    ->sortable(),
                Tables\Columns\TextColumn::make('metodo')
                    ->label('Método')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
                Tables\Columns\TextColumn::make('fecha_pago')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('detalles_count')
                    ->label('Cuotas')
                    ->counts('detalles')
                    ->badge(),
                Tables\Columns\TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (EstadoPago $state): string => $state === EstadoPago::Registrado ? 'Registrado' : 'Anulado')
                    ->color(fn (EstadoPago $state): string => $state === EstadoPago::Registrado ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('registradoPor.name')
                    ->label('Registrado por')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('estado')
                    ->label('Estado')
                    ->options([
                        EstadoPago::Registrado->value => 'Registrado',
                        EstadoPago::Anulado->value => 'Anulado',
                    ]),
                Tables\Filters\SelectFilter::make('metodo')
                    ->label('Método')
                    ->options([
                        'efectivo' => 'Efectivo',
                        'transferencia' => 'Transferencia',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('anular')
                    ->label('Anular')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (Pago $record): bool => $record->estado === EstadoPago::Registrado
                        && (Filament::auth()->user()?->can('reverse', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Anular pago')
                    ->modalDescription('La reversión vuelve a calcular las cuotas y registra el movimiento de egreso. No se borra ningún dato.')
                    ->form([
                        Forms\Components\Textarea::make('motivo')
                            ->label('Motivo')
                            ->required()
                            ->maxLength(200)
                            ->rows(3),
                    ])
                    ->action(function (Pago $record, array $data): void {
                        $actor = Filament::auth()->user();
                        abort_unless($actor instanceof User, 403);

                        Gate::forUser($actor)->authorize('reverse', $record);

                        try {
                            app(PagoService::class)->anular($record, $actor, (string) $data['motivo']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo anular el pago')
                                ->body(collect($exception->errors())->flatten()->first())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Pago anulado')
                            ->body('La operación fue revertida y quedó registrada en el historial financiero.')
                            ->send();
                    }),
            ])
            ->defaultSort('fecha_pago', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas(
            'prestamo',
            fn (Builder $loan): Builder => $loan->visiblePorUsuario($user),
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPagos::route('/'),
            'create' => Pages\CreatePago::route('/crear'),
        ];
    }

    /**
     * Active loans of the authenticated portfolio, keyed by id.
     *
     * @return array<int, string>
     */
    public static function prestamoOptions(): array
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return [];
        }

        $query = Prestamo::query()
            ->with(['grupo', 'cliente.persona'])
            ->visiblePorUsuario($user)
            ->where('estado', EstadoPrestamo::Activo->value);

        return $query->orderBy('id')->get()
            ->mapWithKeys(fn (Prestamo $prestamo): array => [
                $prestamo->id => self::prestamoLabel($prestamo),
            ])
            ->all();
    }

    /**
     * Installments of the selected loan with their outstanding amounts.
     *
     * @return array<int, string>
     */
    public static function cuotaOptions(mixed $prestamoId): array
    {
        if (blank($prestamoId)) {
            return [];
        }

        return CuotaIndividual::query()
            ->with(['participacion.cliente.persona', 'mora'])
            ->whereHas('participacion', fn (Builder $query): Builder => $query->where('prestamo_id', (int) $prestamoId))
            ->where('estado', '!=', EstadoCuota::Cancelada->value)
            ->orderBy('numero_cuota')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (CuotaIndividual $cuota): array => [
                $cuota->id => sprintf(
                    'Cuota %d · %s · Capital S/ %s · Interés S/ %s · Mora S/ %s',
                    $cuota->numero_cuota,
                    trim(($cuota->participacion->cliente->persona->nombre ?? 'Cliente').' '.($cuota->participacion->cliente->persona->apellidos ?? '')),
                    $cuota->monto_capital,
                    $cuota->monto_interes,
                    $cuota->mora?->monto_mora ?? '0.00',
                ),
            ])
            ->all();
    }

    public static function prestamoLabel(?Prestamo $prestamo): string
    {
        if ($prestamo === null) {
            return '—';
        }

        $owner = $prestamo->grupo?->nombre;
        $persona = $prestamo->cliente?->persona;

        if ($owner === null && $persona !== null) {
            $owner = trim($persona->nombre.' '.$persona->apellidos);
        }

        return '#'.$prestamo->id.' · '.($owner ?? 'Préstamo').' · S/ '.$prestamo->monto_solicitado;
    }

    /**
     * @return array<int, string>
     */
    private static function moneyRules(): array
    {
        return ['regex:/^(0|[1-9]\d{0,9})(\.\d{1,2})?$/'];
    }

    /**
     * @return array<string, string>
     */
    private static function moneyMessages(): array
    {
        return ['regex' => 'Usá un monto decimal no negativo, con hasta dos decimales.'];
    }
}
