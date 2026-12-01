# Caja — movimiento_financiero

- **Tabla:** `movimiento_financiero`
- **Modelo:** `App\Models\MovimientoFinanciero`
- **Contexto:** `app/Dominio/Cobranza`

## 1. Identidad

- `tipo`: `ingreso` | `egreso` (`chk_movimiento_tipo`).
- `concepto`: texto libre acotado (desembolso, cobro, reversión, gasto).
- `referencia_tipo` + `referencia_id`: vínculo débil con el hecho de origen
  (`pago`, `prestamo`, `ajuste_deuda`). No hay FK polimórfica en el motor.
- `categoria_id` opcional; `creado_por_id` obligatorio.

## 2. Estados

`registrado` por defecto. **La anulación todavía no tiene semántica definida**
(ver huecos): hoy la corrección se hace con un movimiento contrario, no
cambiando el estado del original.

## 3. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | desembolso de préstamo | `registrado` (egreso) | JO | préstamo `firmado`; misma transacción que las cuotas |
| 2 | — | cobro de cuota | `registrado` (ingreso) | Asesor / JC / JO | misma transacción que el pago |
| 3 | — | reversión de cobro | `registrado` (egreso) | JC | pago anulado; importe igual al original |
| 4 | — | condonación sin efectivo | **ninguno** | JC | sólo `ajuste_deuda`: no hay movimiento de caja |
| 5 | — | retanqueo | dos movimientos espejo | JO | egreso por el desembolso e ingreso por la consolidación, en la misma transacción; neto = diferencia (ADR 0011) |

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-CAJ-1 | Cada hecho de caja genera **exactamente un** movimiento, en la misma transacción |
| INV-CAJ-2 | La reversión es un movimiento nuevo; el original no se edita ni se borra |
| INV-CAJ-3 | Una condonación sin efectivo no crea ingreso ni egreso |
| INV-CAJ-4 | `monto > 0`; el signo lo da `tipo`, nunca un importe negativo |
| INV-CAJ-5 | No hay triggers de base de datos: el asiento lo produce el servicio |
| INV-CAJ-6 | `creado_por_id` identifica al actor real del asiento |
| INV-CAJ-7 | El retanqueo registra egreso e ingreso espejo; el efectivo neto es la diferencia y nunca se omite uno de los dos |

## 5. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Registrar cobro (genera ingreso) | ✓ | ✓ | ✓ | ✓ |
| Registrar desembolso (genera egreso) | — | — | ✓ | ✓ |
| Reversión | — | ✓ | — | ✓ |
| Ver caja ajena | — | ✓ | ✓ | ✓ |

## 6. Derivado

| Valor | Cómo |
|---|---|
| Saldo de caja | `sum(ingreso) − sum(egreso)` de movimientos no anulados |
| Recaudación del período | Ingresos con `referencia_tipo = 'pago'` |
| Conciliación con cobranza | Suma de pagos registrados vs. ingresos de caja del período |

Ninguno se guarda.

## 7. Huecos abiertos

- **Semántica de anulación**: decidir entre `estado = anulado` (con contrapartida)
  o movimiento contrario sin tocar el original. Recomendado: contrapartida, y
  `estado` sólo para marcar el original como compensado.
- `tipo` y `concepto` no comparten vocabulario con `ajuste_deuda.tipo`. Unificar
  antes de reportes.
- `referencia_tipo` es un enum de facto sin validación: una cadena inválida deja
  el asiento huérfano.
