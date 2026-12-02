# ADR 0011 — Retanqueo: consolidar deuda con un préstamo nuevo

- **Estado:** aceptado
- **Fecha:** 2026-11-29
- **Origen:** separado de ADR 0004, que definió el ciclo y la elegibilidad.
- **Enmienda:** ADR 0001 (`prestamos.origen` era texto libre) y parámetros de
  `producto_financiero`.

## Decisión

El retanqueo es un **préstamo nuevo** (`origen = retanqueo`) que consolida las
últimas N cuotas de uno anterior (`prestamo_origen_id`). No es una extensión ni
un `UPDATE` del préstamo viejo. Pasa por el mismo flujo de aprobación y firma;
sólo el desembolso tiene lógica extra.

## Porqué

- `prestamos.origen` era texto libre y `prestamo_origen_id` no tenía semántica ni
  unicidad: nada impedía consolidar dos veces el mismo préstamo.
- La deuda consolidada se vuelve a financiar y devenga interés: ése es el
  producto. El cliente recibe la diferencia en efectivo.
- Mover el saldo sin un pago deja cuotas `pagada` sin hecho que las respalde y
  rompe la derivación del saldo desde `detalles_pago`.

## Guards

1. El producto tiene `permite_retanqueo = true`.
2. El origen está `activo`, es del mismo `tipo` y del mismo dueño (`grupo_id` o
   `cliente_id`).
3. Todas las cuotas del origen, salvo las últimas N, están `pagada`.
4. `1 ≤ N ≤ min(producto.max_cuotas_retanqueo, cuotas del origen)`. N se elige en
   la solicitud y lo aprueba JC.
5. El origen no tiene mora `pendiente` ni `parcialmente_pagada`, salvo
   `permite_retanqueo_en_mora = true` (default `false`). **La mora nunca se
   consolida**: se cobra o se condona antes.
6. `monto_solicitado ≥ saldo_consolidado` y el neto
   `monto_solicitado − saldo_consolidado > 0`.
7. El cliente está `apto` y el monto respeta su tramo (ADR 0004).
8. El origen no fue consolidado antes (`unique(prestamo_origen_id)`).

## Desembolso

Una transacción local (ADR 0008):

1. Bloquear el préstamo origen y sus cuotas.
2. Generar las cuotas del préstamo nuevo sobre `monto_final`.
3. Registrar un `pago` en el origen por el saldo consolidado,
   `metodo = retanqueo`, código `RET-<id>`; los detalles cubren capital e
   interés de las N cuotas.
4. Dos movimientos de caja espejo: egreso por el desembolso completo e ingreso
   por el cobro consolidado. **El efectivo neto es la diferencia.** Se registran
   ambos para no romper INV-CAJ-1 y para que el libro muestre la verdad; los
   reportes de recaudación excluyen `concepto = retanqueo`.
5. Cerrar el origen si corresponde (`finalizado`).

El interés se calcula sobre el `monto_final` completo, no sobre el neto.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| Consolidar sin `pago` ni movimientos y «mover» el saldo | deja cuotas `pagada` sin hecho y rompe el saldo derivado de `detalles_pago` |
| Extender el plazo del préstamo existente | cambia el contrato firmado y pierde la trazabilidad del origen |
| `UPDATE` del saldo del origen | no deja historia ni permite auditar qué cuotas se consolidaron |
| Consolidar la mora | convierte una penalidad en capital financiado |
| Máquina de estados paralela | duplica el flujo sin necesidad; el retanqueo reutiliza el préstamo |

## Consecuencias

- El retanqueo reutiliza el flujo de préstamo; sólo el desembolso tiene lógica
  extra.
- Un origen se consolida una sola vez, garantizado por el motor.
- La caja registra dos asientos por operación; el neto es la diferencia.

## Esquema

`prestamos`: `origen` NOT NULL default `nuevo` con check
`in ('nuevo','retanqueo')`, coherencia con `prestamo_origen_id` y
`unique(prestamo_origen_id)`. `producto_financiero`: `permite_retanqueo` boolean
default false, `max_cuotas_retanqueo` tinyint unsigned default 5 con check ≥ 1,
`permite_retanqueo_en_mora` boolean default false.

## Huecos

- Si el negocio exige doble aprobación del monto, es un cambio de policy, no de
  modelo.
- Retanqueo de un préstamo de otro dueño o de otro tipo queda fuera de alcance.
