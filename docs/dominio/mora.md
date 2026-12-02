# Mora

- **Tablas:** `moras`, `cuota_individual`, `producto_financiero`
  (`tipo_calculo_mora`, `mora_fija_diaria`, `tasa_mora`)
- **Modelo:** `App\Models\Mora`
- **Enum:** `EstadoMora` (`pendiente`, `parcialmente_pagada`, `pagada`,
  `condonada`, `negociada`)
- **Contexto:** `app/Dominio/Mora`
- **ADR:** 0003

## 1. Identidad

- **Una fila por cuota individual**, no por día: es una cuenta de mora.
- `dias_atraso` y `monto_mora` son la foto de `fecha_calculo`.
- Lo cobrado **no se guarda acá**: se deriva de `detalles_pago.monto_mora`.
- La unidad de devengo es la **cuota vencida**, no el grupo ni el integrante.

## 2. Cálculo

| `tipo_calculo_mora` | Fórmula |
|---|---|
| `fijo_por_dia` (actual) | `mora_fija_diaria × días_atraso` |
| `porcentaje_diario` (futuro) | `capital_vencido × tasa_mora × días_atraso` |

Hoy `mora_fija_diaria = 1.00`. Un grupo de 6 con todas sus cuotas impagas
devenga **S/ 6 por día**, porque son seis cuotas vencidas.

Tope: la mora acumulada nunca supera el 100 % del capital vencido de la cuota.

Los parámetros se copian del producto al préstamo al crear. Un cambio posterior
en el producto no afecta préstamos existentes.

## 3. Estados

| Estado | Significado | Terminal |
|---|---|---|
| `pendiente` | Devengada, sin cobrar | No |
| `parcialmente_pagada` | Cobrada en parte | No |
| `pagada` | Cubierta completa | Sí |
| `condonada` | Perdonada sin cobro | Sí |
| `negociada` | Cobro parcial aceptado y cierre por acuerdo | Sí |

`condonada` y `negociada` se distinguen para preservar la recuperación real: la
primera recuperó cero, la segunda recuperó algo. Ambas dejan `ajuste_deuda` con
el importe perdonado, motivo y actor.

## 4. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | devengo diario | `pendiente` | sistema | cuota `vencida` con saldo |
| 2 | `pendiente` | pago parcial | `parcialmente_pagada` | Asesor / JC / JO | aplicado < `monto_mora` |
| 3 | `pendiente` / `parcialmente_pagada` | pago total | `pagada` | Asesor / JC / JO | aplicado = `monto_mora` |
| 4 | `pendiente` / `parcialmente_pagada` | condonación | `condonada` | JC o JO | `ajuste_deuda` por el 100 % del saldo, motivo; marca al cliente `no_apto` (ADR 0010) |
| 5 | `pendiente` / `parcialmente_pagada` | negociación | `negociada` | JC o JO | cobro parcial + `ajuste_deuda` por la diferencia, motivo; marca al cliente `no_apto` (ADR 0010) |

## 5. Invariantes

| ID | Regla |
|---|---|
| INV-MOR-1 | No se devenga sobre cuota `pagada` o `cancelada` |
| INV-MOR-2 | Una sola cuenta de mora por cuota (`unique(cuota_individual_id)`) |
| INV-MOR-3 | `monto_mora` no integra `cuota_individual.monto_total` |
| INV-MOR-4 | `dias_atraso` corresponde a `fecha_calculo`, no a hoy |
| INV-MOR-5 | Primero vence la cuota, después se devenga: dos responsables distintos |
| INV-MOR-6 | Un pago imputa primero capital e interés de la cuota más antigua; la mora va después |
| INV-MOR-7 | La mora nunca supera el 100 % del capital vencido |
| INV-MOR-8 | Condonar o negociar exige `ajuste_deuda` con motivo y actor; nunca borra la mora |
| INV-MOR-9 | El préstamo no finaliza con mora en `pendiente` o `parcialmente_pagada` |

## 6. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Cobrar mora | ✓ (su cartera) | ✓ | ✓ | ✓ |
| Condonar mora | — | ✓ | ✓ | ✓ |
| Negociar mora (cobro parcial + cierre) | — | ✓ | ✓ | ✓ |

## 7. Derivado

| Valor | Cómo |
|---|---|
| Mora cobrada de una cuenta | `sum(detalles_pago.monto_mora)` activos |
| Saldo de mora | `monto_mora − cobrado` |
| "Está en mora" | Cuota `vencida` con saldo |
| Recuperación real | Cobrado / (cobrado + condonado) |

## 8. Huecos abiertos

- Periodicidad exacta del job y tratamiento de feriados.
- Si la negociación debe exigir un pago mínimo (por ejemplo 50 %).
- **Castigo**: condonar o negociar mora marca al cliente `no_apto`. Al pagarse el
  acuerdo corre el castigo y el reingreso reinicia el ciclo en 1 (ADR 0010). Falta
  decidir si una condonación menor, con pago casi total, también castiga.
- Condonación de capital e interés: pertenece a `ajuste_deuda` sobre la cuota, no
  a esta cuenta. Sigue `credito.md` para el efecto en elegibilidad.
