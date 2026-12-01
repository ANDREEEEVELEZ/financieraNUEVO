# ADR 0001 — Un modelo de préstamos con cuota atómica por cliente

- **Estado:** aceptado
- **Fecha:** 2026-11-11
- **Enmiendas:** ADR 0003 (mora), 0004 (elegibilidad y ciclo), 0005 (interés),
  0007 (cartera y propiedad), 0008 (idempotencia de cobros), 0009 (productos).
- **Referencias:** DER, baseline y parámetros en `docs/esquema.md`; ciclo de vida
  e invariantes en `docs/dominio/prestamo.md`.
- **Nota de forma:** esta versión compacta no cambia la decisión. El DER, el
  baseline, las convenciones y los parámetros se movieron a `docs/esquema.md`, y
  la máquina de estados a `docs/dominio/prestamo.md`; el texto es el mismo.

## Decisión

1. **Una sola tabla `prestamos`** con `tipo` (`grupal` | `individual`) y un dueño
   exclusivo: `grupo_id` **o** `cliente_id`, garantizado por el `CHECK`
   `chk_prestamos_dueno`.
2. **`cuota_individual` es la unidad de deuda** y cuelga de `participaciones`, no
   del préstamo: la deuda es de una persona. `UNIQUE (participacion_id,
   numero_cuota)`.
3. **`participaciones`** sostiene la regla «un activo por producto» antes de que
   existan cuotas. Es `prestamo_individual` renombrada y sin totales duplicados.
4. **`pagos` es el hecho, `detalles_pago` la distribución.** Un pago cubre varias
   cuotas del mismo préstamo con un solo `codigo_operacion`; `pagos` no lleva
   `cliente_id` ni `cuota_grupal_id`.
5. **`producto_financiero` es catálogo**; una campaña es una fila con
   `vigencia_desde`/`vigencia_hasta`. El préstamo copia tasa, frecuencia y plazo
   al crearse.
6. **Un solo `movimiento_financiero`**, escrito por el servicio dentro de la
   transacción. Sin triggers y sin tablas espejo.

`cuotas_grupales` deja de ser tabla y pasa a la vista `v_cuotas_grupales`. El
resto de las exclusiones y sus criterios están en `docs/esquema.md` §3.

## Porqué

El esquema de `main` no soporta el negocio:

| Problema | Evidencia |
|---|---|
| No existe la cuota atómica por cliente | sólo `cuotas_grupales` |
| El dinero es texto | `monto_prestado_total` y `monto_pagado` son `string` |
| El desembolso no tiene puerta | nada asigna `activo`; salta de aprobado a finalizado |
| Estados con casing mezclado | 71 `'pendiente'` vs 45 `'Pendiente'` |
| El pago apunta a una cuota grupal | el detalle ya repartía entre clientes |
| La regla 4–6 integrantes no se valida | un contador escrito a mano |
| 35 migraciones con parches encadenados | el esquema final no se lee en un archivo |

Con una tabla, transferir una cuota conserva su identidad y cambia su
`participacion_id`; con dos tablas de préstamo eso obliga a duplicar el contrato.
Sin tablas espejo desaparecen por construcción los descuadres por doble
escritura.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| `prestamo_grupal` / `prestamo_individual` | dos estructuras para el mismo contrato; la transferencia pierde identidad |
| `cuotas_grupales` como tabla espejo sincronizada por observers | es exactamente el patrón que produjo los descuadres de `main` |
| Tabla `aplicacion_pago` nueva | `detalles_pago` ya es esa tabla; sólo le faltaba la cuota atómica y el desglose |
| Triggers de base de datos para el asiento | reparte la escritura financiera entre motor, observers y servicios |
| Mantener los totales por integrante | duplican lo que se deriva de las cuotas |

## Consecuencias

- Un pago puede cubrir varios clientes y cuotas de un préstamo con un código.
- No hay tabla espejo, así que no hay descuadre por doble escritura.
- `participaciones` se escribe al preparar la solicitud, antes de firmar y de
  generar cuotas, para identificar integrantes y montos en la cartilla.
- `v_cuotas_grupales` no es indexable; si el reporting grupal se vuelve caliente,
  se resuelve con índices en `cuota_individual`, no volviendo a la tabla.
- `ajuste_deuda` y `separaciones_clientes` conviven: son preguntas distintas
  (*cuánto condonamos* vs *quién movió a quién*).
- El baseline no define un seguro. Eliminar su columna anterior no significa que
  esté incluido en el interés.

## Huecos

- El reparto de un ajuste por cuota y componente, y el vínculo de una separación
  al préstamo destino, no están especificados. Sus operaciones financieras no se
  habilitan por crear las tablas.
- `audit_logs`, `cliente_scoring` y `metas_mensuales` quedan fuera de alcance y,
  cuando se implementen, agregan tablas propias sobre este baseline.
