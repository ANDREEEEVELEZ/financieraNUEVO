# ADR 0010 — Graduación de ciclo, castigo y reingreso

- **Estado:** aceptado
- **Fecha:** 2026-11-29
- **Origen:** separado de ADR 0004, que definió el catálogo de tramos.
- **Enmienda:** ADR 0003 (la condonación y la negociación marcan `no_apto`).

## Decisión

Al cerrarse un préstamo, el servicio evalúa **una sola vez** cuatro reglas
nombradas contra el tramo del ciclo vigente. Las cuatro verdaderas suben el ciclo
en uno; una sola falsa lo deja igual. **El ciclo nunca baja por mal pago.**

| Regla | Pregunta | Parámetro |
|---|---|---|
| `G1 pago_integro` | ¿Cerró sin condonar ni negociar capital, interés o mora? | `requiere_pago_integro` |
| `G2 atraso_por_cuota` | ¿Ninguna cuota superó el atraso máximo? | `max_atraso_cuota_dias` |
| `G3 atraso_total` | ¿La suma de días de atraso no superó el tope? | `max_atraso_total_dias` |
| `G4 sin_mora_abierta` | ¿No quedó mora `pendiente` ni `parcialmente_pagada`? | siempre |

El castigo es la otra cara: un préstamo que cierra con condonación o negociación
marca al cliente `no_apto` con motivo y actor. Cuando el acuerdo se paga
completo, corre `castigo_hasta = hoy + meses_castigo`; al vencer, el cliente
reingresa **en ciclo 1**.

## Porqué

- Un cliente puede atrasarse 3 días en cada una de 10 cuotas y cumplir `G2`. `G3`
  mide la disciplina completa, no el peor día.
- El castigo no es sólo tiempo: es volver a demostrar pago. Mantener el ciclo
  premiaría al que dejó de pagar.
- Bajar el ciclo por un mal pago castiga dos veces: el cliente ya pagó mora y ya
  quedó `no_apto`.
- Sin `ciclo_evaluado`/`evaluado_en` la evaluación podría correr dos veces y
  subir dos niveles por el mismo cierre.

## Decisión en detalle

### Idempotencia y reversión

El préstamo guarda `ciclo_evaluado`, `graduo` y `evaluado_en`. Si `evaluado_en`
tiene valor, no se vuelve a evaluar. La UI no otorga ciclos: sólo el servicio, al
cerrar.

Si la anulación de un pago devuelve el préstamo a `activo`, se revierte la
graduación **sólo si** el cliente no tiene un préstamo posterior ya desembolsado.
Si lo tiene, la reversión se bloquea y se trata como incidente con JC: bajar el
ciclo de un préstamo ya colocado no es un `UPDATE`, es una decisión.

### Castigo y reingreso

- `no_apto` se marca cuando el préstamo cierra con condonación o negociación. Se
  guardan `motivo_no_apto` y el actor.
- Cuando el acuerdo se paga completo, `castigo_hasta = hoy +
  config('credito.meses_castigo')` (default 3 meses).
- Un job diario devuelve a `apto` cuando `castigo_hasta <= hoy`. Al reingresar,
  `ciclo = 1` y se limpia `castigo_hasta`.
- Si el acuerdo no se paga, sigue `no_apto` sin fecha: no hay reingreso
  automático.
- JC o JO pueden fijar `no_apto` o `apto` a mano, con motivo. El reingreso manual
  también reinicia en ciclo 1.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| Subir el ciclo por monto pagado | no mide disciplina; un cliente puede pagar tarde y en exceso |
| Bajar el ciclo por atraso | castiga dos veces y desincentiva regularizar |
| Reingresar conservando el ciclo | premia al que dejó de pagar |
| Evaluar la graduación desde la UI | permite otorgar ciclos sin hecho que los respalde |
| Castigo sólo por tiempo | el acuerdo impago quedaría sin consecuencia |

## Consecuencias

- El ciclo tiene una razón auditable: el préstamo guarda qué se evaluó y cuándo.
- Un job diario de reingreso es obligatorio.
- La evaluación debe correr exactamente al cierre y nunca desde la UI.

## Esquema

`prestamos`: `ciclo_evaluado` tinyint unsigned nullable, `graduo` boolean
nullable, `evaluado_en` timestamp nullable. `ajuste_deuda`: `mora_id` FK `moras`
nullable y `unique`, `cuota_individual_id` FK nullable, y
`CHECK (mora_id IS NULL OR cuota_individual_id IS NULL)`: un ajuste apunta a una
mora **o** a una cuota, nunca a ambas. `config/credito.php` agrega
`meses_castigo`.

## Huecos

- Separación de deuda y rescate de buenos pagadores (E10) no está definida.
