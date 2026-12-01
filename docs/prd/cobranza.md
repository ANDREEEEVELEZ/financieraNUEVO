# PRD — Cobranza

- **Dominio:** `Cobranza` (`pagos`, `detalles_pago`, `movimiento_financiero`)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/cobranza.md` al abrir R6.1
- **Reglas:** `../dominio/pago.md`, `../dominio/caja.md`,
  `../dominio/cuota.md`, `../dominio/mora.md`
- **ADR:** 0001, 0002, 0003, 0004, 0008

## 1. Problema

El cobro es el momento donde más se rompe la contabilidad: un pago que se aplica
dos veces, una cuota que se cobra sin asiento de caja o una anulación que borra
el original. Hoy no hay un flujo que garantice que la suma de la distribución
iguale el monto cobrado, que el asiento de caja sea parte de la misma
transacción y que la anulación sea un hecho nuevo con contrapartida.

## 2. Actores

| Actor | Alcance |
|---|---|
| `Asesor` | Registra cobros de su cartera |
| `Jefe de creditos` | Cobra, anula con motivo, ve recaudación global |
| `Jefe de operaciones` | Cobra, ve recaudación global; no anula |
| `super_admin` | Todo, con policy |

Fuente: `../dominio/pago.md` §5 y `../dominio/caja.md` §5.

## 3. Alcance

**Dentro**

- Registrar un cobro y distribuirlo entre cuotas, capital, interés y mora, con
  idempotencia por código de operación (R6.1).
- Asiento de caja automático en la misma transacción (R6.2).
- Conciliación cobranza vs. caja por período (R6.2).
- Anulación de pago con conservación del original y contrapartida (R6.3).
- Cobro de mora como parte de la distribución (R7.1–R7.2 lo calculan).

**Fuera**

- Cálculo de la mora devengada (PRD Mora).
- Cronograma y saldos base (PRD Cuotas).
- Desembolso (PRD Préstamos) y retanqueo (PRD Crédito).
- Contabilidad formal o conciliación bancaria.

## 4. Historias de usuario

- Como Asesor, quiero registrar un cobro que cubra varias cuotas y ver cómo se
  distribuye, para no calcular el reparto a mano.
- Como Asesor, quiero que el mismo código de operación no duplique el cobro, para
  reintentar sin miedo.
- Como Jefe de créditos, quiero anular un pago dejando el original y generando la
  contrapartida, para corregir sin romper la auditoría.
- Como Jefe de operaciones, quiero conciliar lo cobrado contra la caja del
  período, para detectar descuadres.

## 5. Casos de uso

### CU-1 — Registrar cobro

- **Actor:** Asesor (su cartera), JC, JO.
- **Precondiciones:** préstamo `activo`; monto > 0; actor identificado;
  distribución explícita.
- **Flujo:** valida que la suma de detalles iguale el monto; aplica a cuotas del
  mismo préstamo sin superar saldos; imputa primero capital e interés de la cuota
  más antigua y la mora después; registra el pago y sus detalles; genera un
  ingreso de caja en la misma transacción.
- **Excepciones:** suma distinta al monto, cuota de otro préstamo, exceso de saldo
  o falta de actor → rechazo total. `codigo_operacion` repetido devuelve el pago
  existente, no crea otro.

### CU-2 — Asiento y conciliación

- **Actor:** sistema.
- **Flujo:** cada hecho de caja produce exactamente un movimiento con
  `referencia_tipo` y `referencia_id`; la conciliación compara la suma de pagos
  registrados contra los ingresos de caja del período.
- **Excepciones:** una condonación sin efectivo no genera movimiento; un
  movimiento huérfano se reporta como error de datos.

### CU-3 — Anular y reversar

- **Actor:** JC con autorización.
- **Precondiciones:** motivo; no existe un pago posterior dependiente; el hecho
  está dentro del período permitido.
- **Flujo:** el pago pasa a `anulado`, sus detalles se anulan, se registra un
  egreso de contrapartida por el mismo importe y se reabre la deuda; si todas las
  cuotas estaban cerradas, el préstamo puede volver a `activo`.
- **Excepciones:** anular un pago anulado → rechazo; editar el original →
  prohibido.

### CU-4 — Cobrar mora

- **Actor:** Asesor, JC, JO.
- **Flujo:** la distribución incluye `monto_mora`; la cuenta de mora pasa a
  `parcialmente_pagada` o `pagada` según lo aplicado.
- **Excepciones:** no se cobra mora sobre una cuota `pagada` o `cancelada`.

### CU-5 — Consolidar por retanqueo

- **Actor:** JO, dentro del desembolso del retanqueo.
- **Flujo:** registra un pago con `metodo = retanqueo` y código `RET-<id>` sobre
  el préstamo origen; detalles de capital e interés de las últimas N cuotas; dos
  movimientos espejo de caja.
- **Excepciones:** el pago de consolidación no es un cobro de mostrador y no se
  anula por el flujo normal; su reversión sigue las reglas del retanqueo.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/pago.md` §3–§4 y `../dominio/caja.md` §3–§4.

Invariantes que cubre esta entrega: `INV-PAG-1` a `INV-PAG-8` y `INV-CAJ-1` a
`INV-CAJ-7`.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R6.1 | La suma de detalles activos iguala `pagos.monto`; todos los detalles son del préstamo del pago; no se supera el saldo de la cuota; el mismo `codigo_operacion` no duplica el cobro; `registrado_por_id` queda fijado |
| R6.2 | Cada hecho genera exactamente un movimiento de caja en la misma transacción; una condonación sin efectivo no genera movimiento; la conciliación del período cuadra cobranza contra caja |
| R6.3 | La anulación conserva el pago original, anula detalles, genera contrapartida por el mismo importe y reabre la deuda; no se borra nada; requiere motivo y autorización |
| R7.2 | El cobro de mora actualiza la cuenta a `parcialmente_pagada` o `pagada` según lo aplicado, sin tocar `monto_total` de la cuota |

## 8. Requisitos no funcionales

- **Transacción local ACID**, no saga: pago, detalles, saldos, mora y caja en un
  solo `DB::transaction()` (ADR 0008).
- Idempotencia real: `unique(codigo_operacion)` en base de datos. Mismo código y
  mismo payload devuelve el pago existente; distinto payload es conflicto.
- Orden de bloqueo estable: préstamo y luego cuotas por `cuota_individual_id`;
  `DB::transaction($fn, 3)` para deadlocks.
- La transacción no llama servicios externos ni envía correos.
- Rate limit en el endpoint de cobro.
- Sin N+1 al listar pagos con su distribución.
- Importes en céntimos en el dominio; strings sólo en el borde.

## 9. Dependencias

- R4.4 / R5.3: cuotas generadas.
- R7.1: mora devengada para poder cobrarla.
- Caja con `referencia_tipo` validado.
- R4.4 / R5.3 para que exista deuda que cobrar.
- `pagos.codigo_operacion` con índice único, parte de esta rebanada (ADR 0008).

## 10. Preguntas abiertas

1. ¿La anulación es sólo de JC o también de JO? El dominio hoy dice JC.
2. Semántica de anulación de `movimiento_financiero`: ¿contrapartida con estado
   `anulado` o sólo movimiento contrario? El dominio recomienda contrapartida.
3. ¿Se permite anular un pago de un período ya cerrado? Falta la regla de cierre
   de caja.
4. ¿El código de operación es único global o por método/caja? Hoy se toma global
   (ADR 0008 §6).
