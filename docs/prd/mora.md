# PRD — Mora

- **Dominio:** `Mora` (`moras`, `cuota_individual` vencida,
  `producto_financiero`)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/mora.md` al abrir R7.1
- **Reglas:** `../dominio/mora.md`, `../dominio/cuota.md`,
  `../dominio/credito.md`
- **ADR:** 0003, 0004

## 1. Problema

La mora se cobra hoy sin una cuenta confiable: no se sabe cuántos días de atraso
tiene cada cuota, cuánto se devengó y cuánto se cobró. El riesgo es doble: cobrar
de más al cliente o dejar de cobrar por olvido. Además, condonar o negociar una
mora cambia la elegibilidad del cliente, y esa consecuencia no está conectada al
hecho que la origina.

## 2. Actores

| Actor | Alcance |
|---|---|
| sistema | Marca `vencida` y devenga mora una vez por día y cuota |
| `Asesor` | Cobra mora de su cartera |
| `Jefe de creditos` | Condona y negocia; ve todo |
| `Jefe de operaciones` | Condona y negocia; ve todo |

Fuente: `../dominio/mora.md` §6.

## 3. Alcance

**Dentro**

- Marcar cuotas `vencidas` con saldo y devengar mora (R7.1).
- Cálculo por `fijo_por_dia` con tope del 100 % del capital vencido (R7.1).
- Cuenta única por cuota, con `dias_atraso` y `monto_mora` a la fecha de cálculo
  (R7.1).
- Vista y reporte por asesor, grupo y antigüedad (R7.2).
- Condonación y negociación con `ajuste_deuda` y efecto en elegibilidad (R7.1 /
  R11.3).
- Cobro de la mora a través de la distribución de pagos (R6.1).

**Fuera**

- Interés moratorio distinto de `fijo_por_dia` y `porcentaje_diario`
  (`porcentaje_diario` queda habilitado por ADR 0003 pero no se implementa hasta
  que el negocio lo pida).
- Separación de moroso y rescate (E10).
- Cálculo de la deuda de capital e interés (PRD Cuotas).

## 4. Historias de usuario

- Como Asesor, quiero ver la mora real de cada cuota de mi cartera, para cobrar
  el monto correcto.
- Como Jefe de créditos, quiero condonar una mora con motivo y que el cliente
  quede `no_apto`, para que el perdón tenga consecuencia crediticia.
- Como Jefe de operaciones, quiero negociar un cobro parcial y cerrar la cuenta,
  para recuperar algo en lugar de nada.
- Como jefatura, quiero un reporte de mora por antigüedad, para priorizar la
  cobranza.

## 5. Casos de uso

### CU-1 — Marcar vencidas y devengar

- **Actor:** sistema (job diario).
- **Precondiciones:** cuota `pendiente` con `fecha_vencimiento < hoy` y saldo > 0.
- **Flujo:** marca la cuota `vencida`; calcula `dias_atraso` y `monto_mora` a la
  fecha de cálculo; aplica el tope del 100 % del capital vencido; crea o
  actualiza la cuenta de mora.
- **Excepciones:** cuota `pagada` o `cancelada` → no devenga; una segunda corrida
  el mismo día no duplica el devengo.

### CU-2 — Cobrar mora

- **Actor:** Asesor, JC, JO.
- **Precondiciones:** cuenta de mora `pendiente` o `parcialmente_pagada`.
- **Flujo:** el detalle de pago aplica `monto_mora`; la cuenta pasa a
  `parcialmente_pagada` o `pagada` según lo aplicado.
- **Excepciones:** no se aplica más que el saldo de mora; la mora no integra
  `monto_total` de la cuota.

### CU-3 — Condonar

- **Actor:** JC, JO.
- **Precondiciones:** mora `pendiente` o `parcialmente_pagada`; motivo y actor.
- **Flujo:** crea `ajuste_deuda` por el 100 % del saldo, deja la mora `condonada`
  y marca al cliente `no_apto`.
- **Excepciones:** sin ajuste o sin motivo → rechazo; la mora no se borra.

### CU-4 — Negociar

- **Actor:** JC, JO.
- **Precondiciones:** cobro parcial registrado; motivo y actor.
- **Flujo:** aplica el cobro parcial, crea `ajuste_deuda` por la diferencia, deja
  la mora `negociada` y marca al cliente `no_apto`.
- **Excepciones:** la diferencia no puede ser negativa; el acuerdo impago no
  habilita el reingreso.

### CU-5 — Reportar

- **Actor:** JC, JO, Asesor (su cartera).
- **Flujo:** agrupa mora por asesor, grupo y antigüedad; usa
  `dias_recuperacion` como umbral de reporte.
- **Excepciones:** un asesor no ve mora de otra cartera; el reporte no muestra
  DNI.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/mora.md` §2–§5 y ADR 0003.

Invariantes que cubre esta entrega: `INV-MOR-1` a `INV-MOR-9`, con efecto en
`INV-CRE-8` (castigo por condonación o negociación).

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R7.1 | El proceso marca `vencida` con saldo y devenga una sola vez por día y cuota; `dias_atraso` y `monto_mora` corresponden a `fecha_calculo`; hay una sola cuenta por cuota; el tope del 100 % se respeta; no devenga sobre cuota pagada o cancelada |
| R7.1 | Condonar exige `ajuste_deuda` por el 100 % con motivo y actor, deja `condonada` y marca al cliente `no_apto`; negociar exige cobro parcial más ajuste por la diferencia y deja `negociada` |
| R7.2 | La vista muestra mora por asesor, grupo y antigüedad; `dias_recuperacion` funciona como umbral; el asesor ve sólo su cartera; el listado no expone datos personales |
| R6.1 | El cobro de mora actualiza la cuenta sin alterar `cuota_individual.monto_total`; el saldo de mora es `monto_mora − cobrado` |

## 8. Requisitos no funcionales

- Job idempotente y repetible: una corrida fallida se puede reintentar sin
  duplicar.
- Índice por `cuota_individual_id` y por `fecha_calculo`.
- Parámetros copiados del producto al préstamo; un cambio de producto no altera
  préstamos existentes.
- Reporte con agregados en SQL, sin N+1.
- Importes en céntimos en el dominio.

## 9. Dependencias

- R7.1 depende de cuotas generadas (R4.4 / R5.3) y del campo `vencida`.
- `ajuste_deuda` con semántica de anulación definida (hueco declarado).
- R11.1 para el efecto `no_apto` y R11.3 para el castigo y reingreso.
- R6.1 para aplicar el cobro de mora.

## 10. Preguntas abiertas

1. Periodicidad exacta del job y tratamiento de feriados.
2. ¿La negociación exige un pago mínimo, por ejemplo 50 %?
3. ¿Una condonación menor, con pago casi total, también castiga al cliente?
4. El castigo corre desde el pago del acuerdo; falta confirmar si un acuerdo en
   partes reinicia el conteo.
