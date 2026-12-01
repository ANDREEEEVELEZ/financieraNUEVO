# Pago

- **Tablas:** `pagos`, `detalles_pago`
- **Modelos:** `App\Models\Pago`, `App\Models\DetallePago`
- **Enums:** `EstadoPago` (`registrado` / `anulado`),
  `EstadoDetallePago` (`activo` / `anulado`)
- **Contexto:** `app/Dominio/Cobranza`

## 1. Identidad

`pagos` es el **hecho**: un cobro con su monto, método, fecha, código de
operación y actor (`registrado_por_id`). `detalles_pago` es la **distribución**
de ese monto entre cuotas (`pago_id`, `cuota_individual_id`, y el desglose
capital / interés / mora).

Un pago puede cubrir varias cuotas de varios integrantes de un mismo préstamo
con un solo código de operación.

## 2. Estados

| Entidad | `registrado` / `activo` | `anulado` |
|---|---|---|
| `pagos` | Cobro válido, afecta saldos | Anulado: no cuenta para saldos |
| `detalles_pago` | Aplicado a la cuota | Anulado: deja de aplicar |

La anulación es **un hecho nuevo**, no una edición: el pago original se conserva,
sus detalles se anulan y se registra la contrapartida en caja.

## 3. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | registrar cobro | `registrado` | Asesor / JC / JO | préstamo `activo`; monto > 0; distribución válida; actor identificado |
| 2 | `registrado` | reversionar | `anulado` | JC con autorización | motivo; contrapartida en `movimiento_financiero`; no existe pago posterior que dependa de él |
| 3 | `anulado` | — | terminal | — | no se reactiva: se registra un cobro nuevo |

El **retanqueo** registra un pago de consolidación con `metodo = retanqueo` y
código `RET-<id>` sobre el préstamo origen. No es un cobro de mostrador: los
detalles cubren capital e interés de las últimas N cuotas y su contrapartida en
caja son dos movimientos espejo (ADR 0011).

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-PAG-1 | `sum(capital + interés + mora)` de los detalles activos = `pagos.monto` |
| INV-PAG-2 | Todos los detalles pertenecen al préstamo del pago |
| INV-PAG-3 | No se aplica más que el saldo de la cuota |
| INV-PAG-4 | Registrar el mismo `codigo_operacion` dos veces no duplica el cobro (idempotencia) |
| INV-PAG-5 | Un pago anulado no cuenta en ningún saldo ni reporte de recaudación |
| INV-PAG-6 | Anular no borra: `delete()` está prohibido también acá |
| INV-PAG-7 | `registrado_por_id` es obligatorio y no se reescribe |
| INV-PAG-8 | Un pago anulado reabre la deuda que había cerrado (puede volver el préstamo a `activo`) |

## 5. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Registrar cobro | ✓ (su cartera) | ✓ | ✓ | ✓ |
| Anular cobro | — | ✓ (con motivo) | — | ✓ |
| Ver recaudación ajena | — | ✓ | ✓ | ✓ |

## 6. Derivado

- Total pagado por cuota.
- Recaudación del día / del asesor.
- Estado del préstamo (`finalizado` cuando todas las cuotas cierran).
- Saldo de caja (ver `caja.md`).

## 7. Huecos abiertos

- **Clave de idempotencia**: hoy `codigo_operacion` no tiene unicidad declarada
  en el esquema. Sin ella, INV-PAG-4 no está garantizada.
- Orden de bloqueo cuando un cobro toca varias cuotas de varios clientes:
  definir orden estable (por `prestamo_id`, `cuota_individual_id`) para evitar
  deadlocks.
- Alcance de la autorización de anulación: ¿sólo JC o también JO?
