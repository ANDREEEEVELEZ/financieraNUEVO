<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            create or replace view v_cuotas_grupales as
            select
                pr.id as prestamo_id,
                ci.numero_cuota,
                min(ci.fecha_vencimiento) as fecha_vencimiento,
                sum(ci.monto_capital) as monto_capital,
                sum(ci.monto_interes) as monto_interes,
                sum(ci.monto_total) as monto_total,
                sum(coalesce(pc.pagado_capital, 0)) as pagado_capital,
                sum(coalesce(pc.pagado_interes, 0)) as pagado_interes,
                sum(case when ci.estado = 'cancelada' then greatest(ci.monto_capital - coalesce(pc.pagado_capital, 0), 0) else 0 end) as condonado_capital,
                sum(case when ci.estado = 'cancelada' then greatest(ci.monto_interes - coalesce(pc.pagado_interes, 0), 0) else 0 end) as condonado_interes,
                sum(case when ci.estado = 'cancelada' then 0 else ci.monto_capital - coalesce(pc.pagado_capital, 0) end) as saldo_capital,
                sum(case when ci.estado = 'cancelada' then 0 else ci.monto_interes - coalesce(pc.pagado_interes, 0) end) as saldo_interes,
                sum(case when ci.estado = 'cancelada' then 0 else ci.monto_total - coalesce(pc.pagado_capital, 0) - coalesce(pc.pagado_interes, 0) end) as saldo_total,
                count(*) as integrantes,
                sum(case when ci.estado = 'cancelada' or (ci.monto_capital = coalesce(pc.pagado_capital, 0) and ci.monto_interes = coalesce(pc.pagado_interes, 0)) then 1 else 0 end) as cuotas_cerradas,
                case
                    when sum(case when ci.estado = 'cancelada' or (ci.monto_capital = coalesce(pc.pagado_capital, 0) and ci.monto_interes = coalesce(pc.pagado_interes, 0)) then 1 else 0 end) = count(*)
                        then case when sum(case when ci.estado = 'cancelada' then 1 else 0 end) > 0 then 'cancelada' else 'pagada' end
                    when sum(case when ci.estado = 'vencida'
                        and (ci.monto_capital > coalesce(pc.pagado_capital, 0)
                            or ci.monto_interes > coalesce(pc.pagado_interes, 0))
                        then 1 else 0 end) > 0 then 'vencida'
                    when sum(coalesce(pc.pagado_capital, 0)) + sum(coalesce(pc.pagado_interes, 0)) > 0 then 'parcial'
                    else 'pendiente'
                end as estado
            from cuota_individual ci
            inner join participaciones pa on pa.id = ci.participacion_id
            inner join prestamos pr on pr.id = pa.prestamo_id
            left join (
                select
                    d.cuota_individual_id,
                    sum(d.monto_capital) as pagado_capital,
                    sum(d.monto_interes) as pagado_interes
                from detalles_pago d
                inner join pagos p on p.id = d.pago_id
                where d.estado = 'activo' and p.estado = 'registrado'
                group by d.cuota_individual_id
            ) pc on pc.cuota_individual_id = ci.id
            where pr.tipo = 'grupal'
            group by pr.id, ci.numero_cuota
            SQL);
    }

    public function down(): void
    {
        DB::statement('drop view if exists v_cuotas_grupales');
    }
};
