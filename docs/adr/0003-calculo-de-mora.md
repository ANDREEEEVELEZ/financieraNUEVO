# ADR 0003 — Cálculo de mora configurable

- **Estado:** aceptado
- **Fecha:** 2026-11-26
- **Enmienda:** ADR 0001, que difería `tipo_calculo_mora` por falta de
  comportamiento definido. Ahora hay dos comportamientos concretos y medibles.
  Los parámetros del producto viven en `docs/esquema.md` §4.

## Decisión en una línea

La mora se calcula con **dos algoritmos nombrados** elegidos por producto
(`fijo_por_dia` y `porcentaje_diario`), con los parámetros copiados al préstamo
al crearse.

## 1. Contexto

Hoy la mora es **S/ 1 por socio atrasado por día**: un grupo de seis integrantes
con la cuota impaga devenga S/ 6 por día, porque cada cuota individual vencida
aporta S/ 1. Es una regla fija, no un porcentaje.

El negocio anticipa migrar a **porcentaje diario sobre capital vencido**
(`tasa_mora`). Sin un parámetro explícito, el día que convivan ambos métodos el
cálculo sería ambiguo y no auditable.

El esquema anterior (antes en ADR 0001 §5) decía textualmente: «`tipo_calculo_mora` y `permite_retanqueo` […]
no forman parte del DER implementado. Se difieren hasta acordar sus valores y
efectos; **no se agrega un parámetro sin comportamiento definido**». Este ADR
define el comportamiento, así que la condición se cumple.

## 2. Decisión

### 2.1 Dos métodos, un contrato

| `tipo_calculo_mora` | Parámetro requerido | Fórmula |
|---|---|---|
| `fijo_por_dia` (**default**) | `mora_fija_diaria` | `mora_fija_diaria × días_atraso` |
| `porcentaje_diario` (futuro) | `tasa_mora` (% diario) | `capital_vencido × tasa_mora × días_atraso` |

La unidad de devengo es **la cuota individual vencida**, no el grupo. El grupo de
seis devenga S/ 6 porque tiene seis cuotas vencidas, no porque se multiplique un
importe por integrantes. Multiplicar otra vez por cantidad de socios es un
defecto de cálculo.

### 2.2 La configuración vive en el producto y se copia al préstamo

- `producto_financiero.tipo_calculo_mora` (string, enum)
- `producto_financiero.mora_fija_diaria` (`decimal(12,2)`, `NULL` cuando el
  método es `porcentaje_diario`)
- `prestamos.tipo_calculo_mora` y `prestamos.mora_fija_diaria`: copiados al
  crear el préstamo, igual que `tasa_interes` y `tasa_mora`.

Un cambio posterior del producto **no** recalcula préstamos existentes.

Validación en el servicio y en el schema del producto:

- `fijo_por_dia` exige `mora_fija_diaria > 0`.
- `porcentaje_diario` exige `tasa_mora > 0`.

### 2.3 Una cuenta de mora por cuota

`moras` guarda **una fila por `cuota_individual_id`**, no una por día: es una
cuenta acumulada. `dias_atraso` y `monto_mora` son la foto de la última
actualización; `fecha_calculo` es cuándo se actualizó.

Lo cobrado no se guarda acá: se deriva de `detalles_pago.monto_mora`. El baseline
ya declara `unique(cuota_individual_id)`.

### 2.4 Estados terminales

| Estado | Significado | Efecto |
|---|---|---|
| `pendiente` | Devengada, sin cobrar | Deuda abierta |
| `parcialmente_pagada` | Cobrada en parte | Deuda abierta |
| `pagada` | Cubierta completa | Ingreso real |
| `condonada` | Perdonada sin cobro | `ajuste_deuda` por el 100 % |
| `negociada` | Cobro parcial aceptado y cierre por acuerdo | `ajuste_deuda` por la diferencia |

`condonada` y `negociada` son distintas a propósito: una recuperó cero y la otra
recuperó algo. Unificarlas destruye el indicador de recuperación.

Las tres últimas son terminales y **sí** permiten cerrar el préstamo.

### 2.5 Devengo y tope

- Job diario (00:05) recalcula las cuotas vencidas y actualiza su cuenta de mora.
- La UI no escribe mora: sólo la muestra.
- Tope: la mora acumulada no supera el **100 % del capital vencido** de la cuota.
- La mora nunca integra `cuota_individual.monto_total` (ver `cuota.md`).

### 2.6 Imputación de pagos

1. Capital e interés de la cuota **más antigua impaga**.
2. Mora de esa misma cuota.
3. Nunca se aplica a una cuota posterior mientras una anterior tenga saldo.

La mora es negociable; el cronograma no.

## 3. Cambios de esquema

Mientras no existan datos de producción, se edita la migración original. No se
agrega una migración de parche.

| Tabla | Cambio |
|---|---|
| `producto_financiero` | `tipo_calculo_mora` string(20) default `fijo_por_dia`; `mora_fija_diaria` decimal(12,2) nullable |
| `prestamos` | `tipo_calculo_mora` string(20); `mora_fija_diaria` decimal(12,2) nullable |
| `moras` | ya tiene `unique(cuota_individual_id)` en el baseline; no requiere cambio |
| `app/Enums/EstadoMora` | agrega `Condonada` y `Negociada` (no es cambio de esquema) |

Verificación de esquema en el producto, en el servicio (no sólo en la UI).

ADR 0010 agrega el vínculo explícito entre el ajuste y la mora
(`ajuste_deuda.mora_id`), necesario para auditar qué cuenta se condonó o negoció.

## 4. Consecuencias

- Cambiar de método es configuración por producto, no un despliegue.
- La mora histórica no se recalcula nunca.
- El tope evita que una cuota de S/ 100 acumule S/ 500 de penalidad.
- Se puede reportar recuperación real distinguiendo cobrado, condonado y negociado.

## 5. Fuera de alcance

- Scoring y castigo por mora: ADR 0010 y `docs/dominio/credito.md`.
- Condonación de capital e interés: `ajuste_deuda` sobre la cuota, no sobre mora.
- Retanqueo: ADR 0011.
