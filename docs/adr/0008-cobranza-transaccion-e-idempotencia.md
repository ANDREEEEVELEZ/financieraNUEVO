# ADR 0008 — Cobranza: transacción local, idempotencia y concurrencia

- **Estado:** aceptado
- **Fecha:** 2026-11-28
- **Enmienda:** ADR 0001 (índice de `pagos.codigo_operacion`).
- **Ámbito:** registro, anulación y reversión de cobros. No cambia la mora
  (ADR 0003) ni el retanqueo (ADR 0011).

## Decisión en una línea

Un cobro es una **transacción local ACID** con **clave de idempotencia única**,
bloqueo pesimista en orden estable y una compensación explícita para la
anulación; **no hay saga**.

## 1. Contexto

Un cobro toca `pagos`, `detalles_pago`, saldos de `cuota_individual`, `moras` y
`movimiento_financiero`. Todo vive en la misma base MySQL y en el mismo
monolito. `pagos.codigo_operacion` tiene índice pero no unicidad, así que un
reintento puede duplicar el cobro. La anulación no puede borrar el original.

La pregunta era si convenía una saga. No: una saga coordina transacciones
distribuidas entre servicios o bases distintas, con consistencia eventual y
compensaciones. Acá no hay servicios ni bases separadas; hay un `BEGIN` y un
`COMMIT`.

## 2. Decisiones

### 2.1 Una transacción local por cobro

`DB::transaction()` envuelve, en este orden:

1. Bloqueo del préstamo (`lockForUpdate`).
2. Bloqueo de las cuotas afectadas, ordenadas por `cuota_individual_id`.
3. Inserción del pago y sus detalles.
4. Actualización de la cuenta de mora, si se cobra mora.
5. Inserción del movimiento de caja.
6. Recalculo del estado del préstamo, si corresponde.

Si falla cualquier paso, se revierte todo. No hay estados intermedios ni
eventos.

### 2.2 Idempotencia por clave de negocio

`pagos.codigo_operacion` pasa a `unique()`. En MySQL una columna nullable admite
varios `NULL`, así que el cobro manual sin código sigue funcionando.

Regla del servicio:

- Código informado → `createOrFirst` por `codigo_operacion`.
- Mismo código + mismo préstamo + mismo monto → devuelve el pago existente, no
  crea otro.
- Mismo código + distinto préstamo o monto → conflicto, no se aplica nada.
- Código nulo → siempre crea un pago nuevo.

La unicidad es la garantía; el `first()` previo es sólo una optimización. Sin el
índice, dos procesos concurrentes pueden pasar el `first()` y duplicar.

### 2.3 Concurrencia: bloqueo pesimista en orden estable

- `lockForUpdate` sobre el préstamo primero.
- Cuotas siempre ordenadas por `cuota_individual_id`, sin importar el orden del
  request.
- `DB::transaction($fn, 3)` para reintentar deadlocks.
- La transacción no llama servicios externos, no envía correos y no espera HTTP.

La idempotencia y el reintento son complementarios: el reintento resuelve el
deadlock, la unicidad evita el doble cobro si el primer intento sí commiteó.

### 2.4 Anulación: hecho nuevo, no saga

Anular no es compensar una transacción distribuida. Es un **hecho de negocio
nuevo**:

1. El pago original pasa a `anulado`; no se borra.
2. Sus detalles pasan a `anulado`.
3. Se registra un egreso de caja por el mismo importe.
4. Se reabre el saldo de las cuotas afectadas.
5. Si el préstamo estaba cerrado, puede volver a `activo`.

Todo en una transacción. Si algo falla, no se anula nada.

### 2.5 Lo que no se usa

| Rechazado | Motivo |
|---|---|
| Saga / orquestación | No hay transacción distribuida que coordinar |
| Outbox / event bus | No hay broker ni consumidor externo |
| CQRS / proyecciones | El saldo es un `SUM`, no una vista materializada |
| Repositorios / DTOs | Capas sin regla propia |
| Bloqueo optimista solo | No evita el doble cobro; la unicidad sí |
| Triggers de base de datos | Reparten la escritura financiera entre motor y servicio |

Una pasarela de pago externa cambiaría el análisis: ahí sí se justifica un
outbox y una máquina de estados para esa integración. No para la caja interna.

## 3. Cambios de esquema

| Tabla | Cambio |
|---|---|
| `pagos` | `codigo_operacion` pasa de `index()` a `unique()`; sigue nullable |

Se edita la migración original. No hay migración de parche.

## 4. Consecuencias

- Un reintento del mismo cobro no duplica el pago ni el asiento.
- Un deadlock se reintenta sin efecto secundario.
- La anulación conserva la historia y deja contrapartida.
- El servicio es el único punto de escritura financiera.
- El costo es una transacción corta con locks; no hay consistencia eventual que
  explicar ni compensar.

## 5. Fuera de alcance

- Pasarela de pago externa.
- Cierre de caja y período contable.
- Anulación de un pago de un período ya cerrado.
- Autorización de la anulación más allá de JC (sigue abierta).

## 6. Huecos abiertos

- ¿La anulación también la puede hacer JO? Hoy el dominio dice JC.
- ¿Qué pasa si se anula un pago de un período cerrado? Falta la regla de cierre.
- ¿El código de operación es único global o por método/caja? Hoy se toma global.
