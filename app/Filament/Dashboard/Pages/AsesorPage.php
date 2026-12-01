<?php

namespace App\Filament\Dashboard\Pages;

use App\Models\Prestamo;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AsesorPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static string $view = 'filament.dashboard.pages.asesor';

    protected static ?string $navigationLabel = 'Panel asesor';

    protected static ?string $title = 'Panel asesor';

    public function getViewData(): array
    {
        $user = request()->user();
        if (! $user instanceof User || ! $user->hasActiveAccess()) {
            abort(403);
        }

        $asesorId = $user->hasRole('Asesor') ? $user->asesor?->id : null;
        $visible = Prestamo::query()->visiblePorUsuario($user)->select('prestamos.id')->getQuery();
        $query = $this->portfolioQuery($visible, request('desde'), request('hasta'));
        $loans = $query->get();
        $totals = DB::query()->fromSub($query, 'portfolio')->selectRaw(
            'coalesce(sum(mora_pendiente), 0) as mora,
             coalesce(sum(saldo_capital), 0) as capital,
             coalesce(sum(saldo_interes), 0) as interes'
        )->first();

        return [
            'prestamos' => $loans,
            'totalGrupos' => DB::table('grupos')->when($asesorId !== null, fn ($q) => $q->where('asesor_id', $asesorId))->count(),
            'totalClientes' => DB::table('clientes')->when($asesorId !== null, fn ($q) => $q->where('asesor_id', $asesorId))->count(),
            'totalPrestamos' => $loans->count(),
            'totalPagos' => (int) $loans->sum('pagos_count'),
            'totalMora' => (string) $totals->mora,
            'totalSaldoCapital' => (string) $totals->capital,
            'totalSaldoInteres' => (string) $totals->interes,
            'mensaje' => null,
        ];
    }

    private function portfolioQuery(Builder $visible, ?string $desde, ?string $hasta): Builder
    {
        $applied = DB::table('detalles_pago as d')->join('pagos as pg', 'pg.id', '=', 'd.pago_id')
            ->where('d.estado', 'activo')->where('pg.estado', 'registrado')
            ->whereIn('pg.prestamo_id', clone $visible)
            ->select('d.cuota_individual_id')
            ->selectRaw('sum(d.monto_capital) as capital, sum(d.monto_interes) as interes, sum(d.monto_mora) as mora')
            ->groupBy('d.cuota_individual_id');

        $debt = DB::table('cuota_individual as ci')->join('participaciones as pa', 'pa.id', '=', 'ci.participacion_id')
            ->leftJoinSub($applied, 'a', 'a.cuota_individual_id', '=', 'ci.id')
            ->leftJoin('moras as m', 'm.cuota_individual_id', '=', 'ci.id')
            ->whereIn('pa.prestamo_id', clone $visible)->select('pa.prestamo_id')
            ->selectRaw("sum(ci.monto_total) as monto_total,
                sum(case when ci.estado = 'cancelada' then 0 else ci.monto_capital - coalesce(a.capital, 0) end) as saldo_capital,
                sum(case when ci.estado = 'cancelada' then 0 else ci.monto_interes - coalesce(a.interes, 0) end) as saldo_interes,
                sum(case when ci.estado = 'cancelada' then 0 else greatest(coalesce(m.monto_mora, 0) - coalesce(a.mora, 0), 0) end) as mora_pendiente,
                max(case when ci.estado = 'cancelada' then null else m.estado end) as mora_estado")
            ->groupBy('pa.prestamo_id');

        $payments = DB::table('pagos')->where('estado', 'registrado')->whereIn('prestamo_id', clone $visible)
            ->select('prestamo_id')->selectRaw('sum(monto) as total, count(*) as total_count')->groupBy('prestamo_id');

        return DB::table('prestamos as p')
            ->leftJoin('grupos as g', 'g.id', '=', 'p.grupo_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->leftJoin('personas as pe', 'pe.id', '=', 'c.persona_id')
            ->leftJoinSub($debt, 'debt', 'debt.prestamo_id', '=', 'p.id')
            ->leftJoinSub($payments, 'paid', 'paid.prestamo_id', '=', 'p.id')
            ->select(['p.id as prestamo_id', 'p.tipo', 'p.estado as prestamo_estado', 'p.numero_cuotas', 'p.fecha_solicitud',
                'g.nombre as grupo_nombre', 'pe.nombre as cliente_nombre', 'pe.apellidos as cliente_apellidos', 'debt.mora_estado'])
            ->selectRaw('coalesce(debt.monto_total, 0) as monto_total,
                coalesce(debt.saldo_capital, 0) as saldo_capital, coalesce(debt.saldo_interes, 0) as saldo_interes,
                coalesce(debt.mora_pendiente, 0) as mora_pendiente,
                coalesce(paid.total, 0) as pagos_total, coalesce(paid.total_count, 0) as pagos_count')
            ->selectRaw('(select person.nombre from participaciones part join clientes client on client.id = part.cliente_id
                join personas person on person.id = client.persona_id where part.prestamo_id = p.id order by part.id limit 1) as participante_nombre')
            ->selectRaw('(select person.apellidos from participaciones part join clientes client on client.id = part.cliente_id
                join personas person on person.id = client.persona_id where part.prestamo_id = p.id order by part.id limit 1) as participante_apellidos')
            ->whereIn('p.id', $visible)
            ->when($desde, fn ($q) => $q->whereDate('p.fecha_solicitud', '>=', $desde))
            ->when($hasta, fn ($q) => $q->whereDate('p.fecha_solicitud', '<=', $hasta))
            ->orderByDesc('p.id')->limit(100);
    }
}
