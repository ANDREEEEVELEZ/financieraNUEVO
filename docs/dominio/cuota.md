# Cuota

Cubre dos cosas distintas que no deben confundirse:

- **Cuota individual** (`cuota_individual`): la unidad de deuda. Tiene estado
  propio.
- **Cuota grupal** (`v_cuotas_grupales`): una **proyección** de las cuotas
  individuales de los integrantes. No tiene tabla ni estado propio.

- **Modelos:** `App\Models\CuotaIndividual`, `App\Models\CuotaGrupal` (sólo lectura)
- **Enums:** `EstadoCuota` (individual); la proyección usa sus propios valores
- **Contexto:** `app/Dominio/Cuotas`

## 1. Identidad

- `cuota_individual` cuelga de `participacion_id`, no del préstamo. Esa es la
  razón por la que transferir un integrante no mueve la deuda.
- `numero_cuota` único por participación, 1..`numero_cuotas`.
- Importes: `monto_capital`, `monto_interes`, `monto_total = capital + interés`.
  La mora **no** forma parte de `monto_total`.

## 2. Estados

### Cuota individual — `EstadoCuota`

| Estado | Significado | Dueño |
|---|---|---|
| `pendiente` | Vence en el futuro o no venció con saldo | Asesor |
| `vencida` | `fecha_vencimiento < hoy` y saldo > 0 | Proceso de mora |
| `pagada` | Saldo de capital e interés = 0 | — |
| `cancelada` | Condonada o ajustada a cero | JC |

**No existe `parcial` en la cuota individual.** Un pago parcial deja `pendiente`
o `vencida` con saldo mayor que cero. `parcial` es un valor de la proyección
grupal.

### Cuota grupal — proyección

Valores: `pendiente`, `parcial`, `vencida`, `pagada`, `cancelada`, calculados por
la vista con este orden: todas cerradas → `cancelada` si alguna lo está, si no
`pagada`; alguna `vencida` con saldo → `vencida`; algún pago aplicado →
`parcial`; si no → `pendiente`.

## 3. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | desembolso | `pendiente` | sistema | sólo desde `firmado`, una vez por préstamo |
| 2 | `pendiente` | vence con saldo | `vencida` | proceso de mora | `fecha_vencimiento < hoy` y saldo > 0 |
| 3 | `pendiente` | pago total | `pagada` | Asesor / JC / JO | saldo de capital e interés = 0 |
| 4 | `vencida` | pago total | `pagada` | Asesor / JC / JO | idem |
| 5 | `pendiente` o `vencida` | condonación | `cancelada` | JC | ajuste de deuda registrado con motivo |
| 6 | `pagada` | anulación del pago | `pendiente` o `vencida` | JC con autorización | contrapartida registrada; nunca edición directa |

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-CUO-1 | `monto_total = monto_capital + monto_interes` |
| INV-CUO-2 | Por cuota, capital e interés pagados no superan sus importes originales |
| INV-CUO-3 | Un pago no puede aplicarse a una cuota de otro préstamo |
| INV-CUO-4 | `numero_cuota` único por participación, sin huecos hasta `numero_cuotas` |
| INV-CUO-5 | El desembolso genera todas las cuotas en una transacción, una sola vez |
| INV-CUO-6 | `vencida` nunca se escribe desde la UI: la fija el proceso de mora |
| INV-CUO-7 | `pagada` exige saldo cero; no se marca por decisión manual |

## 5. Quién puede qué

- **Asesor / JC / JO**: registrar pagos (vía `pago.md`).
- **JC**: condonar (deja `cancelada`).
- **Nadie** edita importes de una cuota generada. Un error se corrige con
  ajuste o reversión, no con `update()`.

## 6. Derivado

| Valor | Cómo |
|---|---|
| Saldo de la cuota | `monto_total − sum(detalles_pago activos)` |
| Cuota grupal completa | Vista `v_cuotas_grupales` |
| Condenado | `cancelada` con importe original menos pagado |
| Cuotas cerradas | `pagada` o `cancelada` |

`cuota_individual.estado = vencida` es la única excepción materializada, por
costo de reporte. Se recalcula; no se edita a mano.

## 7. Huecos abiertos

- Periodicidad exacta del recálculo de `vencida` (diario vs. por consulta).
- Si un pago parcial debe admitir estado propio en la cuota individual. Hoy la
  respuesta es no: el saldo lo expresa.
- `participaciones.estado` (default `activa`) no tiene máquina definida; afecta
  el cierre de un préstamo grupal.
