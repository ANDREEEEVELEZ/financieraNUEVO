# ADR 0005 — Cálculo de interés y cronograma

- **Estado:** aceptado
- **Fecha:** 2026-11-26
- **Enmienda:** ADR 0001, que difería el algoritmo de `tasa_interes`. Los
  parámetros del producto viven en `docs/esquema.md` §4.
- **Ámbito:** generación del cronograma de cuotas. No cambia mora (ADR 0003) ni
  retanqueo (ADR 0011).

## Decisión en una línea

Interés **simple flat por período** sobre el monto desembolsado, tasa expresada
en **puntos porcentuales**, método y período **explícitos por producto**, y
cronograma calculado en **céntimos enteros** con la última cuota absorbiendo el
resto del capital.

## 1. Contexto

El esquema anterior (antes en ADR 0001 §5) dejó el algoritmo pendiente: «`tasa_interes` […] se copia al
préstamo al crearse; el algoritmo y su periodicidad deben definirse antes de
habilitar el cálculo». Hasta hoy el negocio opera con interés flat, pero la regla
no estaba escrita. Sin este ADR, `docs/dominio/prestamo.md` sigue declarando el
cálculo pendiente y R4.1 no puede generar el cronograma que exige mostrar.

## 2. Decisiones

### 2.1 La tasa se guarda en puntos porcentuales

`tasa_interes` es `decimal(6,3)` y se interpreta como **puntos porcentuales por
período**:

```text
3.500  =  3.5 % por período
interés = base × tasa_interes / 100
```

La división por 100 ocurre **en un solo lugar**: el servicio de cronograma. Ni la
UI, ni el modelo, ni el reporte la repiten.

**Por qué no una fracción (`0.035`):** la UI y el negocio hablan en porcentaje.
Con tres decimales, una fracción sólo llega a pasos de 0.1 %; en puntos
porcentuales llega a 0.001 %. Además, guardar `0.035` invita a un error de factor
100 en cada borde.

### 2.2 El período de la tasa es explícito

`periodo_tasa_interes` toma `diario`, `semanal`, `quincenal`, `mensual` o
`anual`, y se copia al préstamo junto con la tasa.

En esta versión **debe coincidir con `frecuencia_pago`**. Si no coincide, el
servicio lanza una excepción de dominio.

**Por qué:** convertir una tasa mensual a una frecuencia semanal exige una
convención de días (30/360 frente a 12/52) que el negocio no definió. Inventarla
sería peor que rechazarla. El campo existe desde ahora para no migrar después;
la conversión entre períodos será su propio ADR.

### 2.3 El método es configurable, con una sola posición habilitada

`tipo_calculo_interes` es `string(20)` con default `flat` y
`CHECK (tipo_calculo_interes in ('flat'))` en producto y préstamo.

Agregar `sobre_saldo` u otro método exige un ADR que defina su fórmula y ampliar
el `CHECK`. No se acepta un valor de configuración sin comportamiento: es la
misma regla que el esquema anterior aplicó a la mora.

### 2.4 Fórmula flat

Sea `base = monto_final` (el monto realmente desembolsado) y `n = numero_cuotas`:

```text
interés por cuota   = redondear(base × tasa_interes / 100)     [céntimos]
interés total       = interés por cuota × n
capital por cuota   = intdiv(base, n)                          [céntimos]
resto de capital    = base mod n                               -> última cuota
cuota_i             = capital_i + interés por cuota
```

- `sum(capital_i) = base` exacto.
- `sum(interés) = interés por cuota × n`.
- El interés de cada cuota es idéntico; la última sólo difiere si el capital no
  se divide exacto.
- **Pagar antes no rebaja el interés.** El flat se devenga por período, no sobre
  saldo insoluto. Un pago anticipado se imputa según ADR 0003.
- La mora no integra la cuota: es otra cuenta (ADR 0003).

### 2.5 Fechas del cronograma

La cuota `i` vence en `fecha_desembolso + i períodos`, para `i = 1..n`. La primera
cuota **no** vence el día del desembolso.

| Frecuencia | Desplazamiento |
|---|---|
| `diario` | +1 día |
| `semanal` | +7 días |
| `quincenal` | +15 días |
| `mensual` | +1 mes con `addMonthNoOverflow()` |

`addMonthNoOverflow()` evita que un desembolso del 31 de enero produzca un 3 de
marzo: la cuota cae en el último día del mes cuando el día no existe.

### 2.6 Redondeo en céntimos

Todo el cálculo ocurre en céntimos enteros (ADR 0002). El redondeo es half-up
sobre el interés de una cuota, y el resto del capital va a la última.

Ejemplo — S/ 1 000 al 3,5 % semanal, 10 cuotas:

```text
base            = 100 000 céntimos
interés/cuota   = redondear(100 000 × 3.5 / 100) = 3 500 céntimos (S/ 35)
capital/cuota   = 10 000 céntimos (S/ 100)
cuota           = 13 500 céntimos (S/ 135)
total           = 135 000 céntimos (S/ 1 350)
```

Ejemplo — S/ 1 000 en 3 cuotas: `intdiv(100 000, 3) = 33 333` con resto 1. Las
dos primeras cuotas llevan S/ 333,33 de capital y la última S/ 333,34.

### 2.7 Copia al préstamo y momento de cálculo

- `tasa_interes`, `periodo_tasa_interes` y `tipo_calculo_interes` se copian del
  producto al crear el préstamo. Un cambio posterior del producto no afecta
  préstamos existentes.
- El cronograma se genera **una sola vez**, al desembolsar (INV-PRE-5), en la
  misma transacción que las cuotas y el egreso de caja.
- Un **retanqueo** calcula interés sobre el `monto_final` completo, no sobre el
  neto entregado (ADR 0011).

## 3. Cambios de esquema

Se edita la migración original; no se agrega un parche.

| Tabla | Cambio |
|---|---|
| `producto_financiero` | `periodo_tasa_interes` string(20), check en (`diario`, `semanal`, `quincenal`, `mensual`, `anual`); `tipo_calculo_interes` string(20) default `flat`, check `in ('flat')` |
| `prestamos` | `periodo_tasa_interes` string(20); `tipo_calculo_interes` string(20) default `flat`; mismos checks |
| `app/Enums` | `PeriodoTasa`, `TipoCalculoInteres` (no son cambio de esquema) |

`frecuencia_pago` mantiene sus valores (`diario`, `semanal`, `quincenal`,
`mensual`). La igualdad con `periodo_tasa_interes` se valida en el servicio, no
con un `CHECK` cruzado, para no bloquear la conversión futura con una migración.

## 4. Consecuencias

- El cronograma es reproducible y exacto en céntimos: no hay diferencias de un
  centavo entre la suma de cuotas y el total.
- Un solo punto divide por 100; el resto del sistema habla en céntimos.
- Cambiar de método o de período es una decisión con ADR, no un ajuste silencioso
  de configuración.
- El producto puede declarar tasa y pago semanal, o ambos mensuales, sin tocar
  código.

## 5. Fuera de alcance

- Conversión de tasa entre períodos distintos (30/360 frente a 12/52).
- Interés sobre saldo insoluto, compuesto o por tramos.
- Rebaja de interés por pago anticipado.
- Mora (ADR 0003) y retanqueo (ADR 0011).

## 6. Huecos abiertos

- La convención de conversión si algún día `periodo_tasa_interes` y
  `frecuencia_pago` difieren. Hasta entonces, el servicio rechaza la diferencia.
- Si el negocio pide interés sobre saldo, se escribe su ADR y se amplía el
  `CHECK` de `tipo_calculo_interes`.
