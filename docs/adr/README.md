# ADR — índice de decisiones

Un ADR registra **una decisión y su porqué**. No es un manual ni una spec: es el
acta de una decisión que ya se tomó. Un ADR aceptado no se reescribe; se
**enmienda** con otro ADR y se anota en su cabecera.

## Cómo se lee

- **No se leen todos.** El task file de la rebanada nombra el ADR que aplica.
- Si no sabés cuál aplica, escaneá la tabla de abajo (una línea por decisión) y
  abrí **uno**.
- Para el esquema, `docs/esquema.md` es la fuente: DER, baseline y parámetros.
  ADR 0001 sólo registra la decisión de modelado.
- Las reglas de negocio viven en `docs/dominio/`; el ADR sólo dice qué se decidió
  y por qué.

## Formato

Un ADR se lee en dos minutos. Si no, lo que sobra no es una decisión: es spec,
regla de negocio o código. Eso va a `docs/dominio/`, al DER o al repositorio.

```markdown
# ADR NNNN — <decisión, en imperativo>

- **Estado:** aceptado | reemplazado por NNNN
- **Fecha:** YYYY-MM-DD
- **Enmienda:** NNNN (solo si cambia una decisión anterior)

## Decisión

Una o dos frases. Qué se hace, sin narrativa.

## Porqué

3–5 bullets con la restricción real: negocio, dinero, concurrencia, operación.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| ... | ... |

## Consecuencias

- Qué queda obligatorio.
- Qué queda prohibido.
- Qué costo se acepta.

## Huecos

Solo si hay una decisión pendiente que bloquea algo. Si no, se omite.
```

Límite blando: **60 líneas**. Si se pasa, el excedente es referencia y se mueve.

Prueba de humo:

1. ¿Dice qué se decidió y por qué, sin obligarte a abrir el código?
2. ¿Dice qué se descartó y por qué, para no re-litigarlo?
3. ¿Un agente puede saber si sigue vigente sin leer los otros ADR?
4. ¿Se lee en dos minutos?

## Decisiones

| ADR | Decisión en una línea | Estado | Enmienda a |
|---|---|---|---|
| [0001](0001-modelo-de-prestamos.md) | Una sola tabla `prestamos` con `tipo` y dueño exclusivo, cuotas atómicas por cliente, libros separados para pago y distribución, y catálogo de producto; DER en `docs/esquema.md` | aceptado | — |
| [0002](0002-monolito-modular.md) | Monolito modular: `Dominio` sin framework, `Aplicacion` para servicios transaccionales, adaptadores Filament/Http; sin repositorios ni capa DTO | aceptado | — |
| [0003](0003-calculo-de-mora.md) | Mora configurable por producto y copiada al préstamo; devengo idempotente por cuota y día | aceptado | 0001 |
| [0004](0004-elegibilidad-ciclo-tramos.md) | `estado` (cartera) ≠ `elegibilidad` (crédito) ≠ `ciclo` (monto); el tramo es catálogo y el límite es por persona | aceptado | 0001 |
| [0005](0005-calculo-de-interes.md) | Interés `flat` sobre `monto_final`, tasa en puntos porcentuales por período, capital por `intdiv` y resto a la última cuota | aceptado | 0001 |
| [0007](0007-cartera-y-propiedad-del-prestamo.md) | Dueño actual (`asesor_id` NOT NULL) más origen inmutable; reasignar mueve los préstamos no terminales; un asesor con deuda no se retira | aceptado | 0001 |
| [0008](0008-cobranza-transaccion-e-idempotencia.md) | Cobro como transacción local ACID con `unique(codigo_operacion)`; sin saga; la anulación es un hecho nuevo con contrapartida | aceptado | 0001 |
| [0009](0009-productos-financieros.md) | Producto como catálogo (`activo`/`inactivo`); «vigente» derivado de la ventana; `super_admin` administra, JC/JO leen métricas, Asesor solicita | aceptado | 0001 |
| [0010](0010-graduacion-castigo-reingreso.md) | Graduación por cuatro reglas al cierre; el ciclo nunca baja por mal pago; la condonación castiga con reingreso en ciclo 1 | aceptado | 0003 |
| [0011](0011-retanqueo.md) | Retanqueo como préstamo nuevo que consolida las últimas N cuotas, con guards y desembolso transaccional | aceptado | 0004 |
| [0012](0012-credenciales-de-primer-acceso.md) | Contraseña inicial = DNI con bandera `must_change_password`; el panel bloquea hasta el cambio; login por correo | aceptado | — |

## Estados

| Estado | Significado |
|---|---|
| `propuesto` | Escrito y en discusión; no obliga |
| `aceptado` | Rige el código y las revisiones |
| `reemplazado` | Otro ADR lo sustituye; se conserva por historia |

## Reglas

- Un ADR por decisión. Varias decisiones en un archivo se separan cuando una
  puede cambiar sin la otra.
- **Un ADR nuevo agrega su fila a este índice en el mismo commit**, con su
  archivo `NNNN-<slug>.md` y el siguiente número libre. `AGENTS.md` no se
  reescribe ni se le agrega una lista de ADR: el índice es la única fuente de
  descubrimiento.
- No se crea un ADR para una rebanada que no toma una decisión nueva.
- Si el ADR pasa de 60 líneas, el excedente es referencia: las reglas van a
  `docs/dominio/` y el esquema al DER. No se comprime la explicación hasta
  dejarla vaga; se mueve lo que no es decisión.
- Sin sección «Contexto» narrativa: el porqué va en bullets con la restricción
  real.
- Una enmienda no borra el texto original: agrega el cambio y se anota en la
  cabecera del ADR enmendado.
- Si el ADR y `docs/dominio/` se contradicen, gana el dominio y el ADR se
  enmienda en el mismo commit.
