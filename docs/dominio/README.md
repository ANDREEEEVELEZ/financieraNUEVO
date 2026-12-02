# Dominio — especificación operativa

Este directorio describe **qué es verdad** en el negocio: estados, transiciones,
invariantes, quién puede hacer qué y qué se calcula en vez de guardarse.

No es un ADR (las decisiones están en `docs/adr`) ni un manual de usuario. Es la
fuente que citan las rebanadas (`docs/product-backlog.md`), las specs de ODD y
los tests.

`prestamo.md` es la fuente del ciclo de vida y las invariantes del préstamo; el
ADR 0001 sólo registra la decisión de modelado y `docs/esquema.md` el esquema.

## Formato de cada página

1. **Identidad** — tabla, modelo, enum de estado, claves únicas.
2. **Estados** — cada estado con el rol que "tiene la pelota".
3. **Transiciones** — disparador, desde, hacia, actor, guarda.
4. **Invariantes** — numeradas `INV-<entidad>-<n>`, cada una un test con ese nombre.
5. **Quién puede qué** — actor × acción.
6. **Derivado** — lo que se calcula y nunca se escribe.
7. **Huecos abiertos** — lo que falta decidir antes de implementar.

Regla de oro: **una transición inválida lanza excepción**. No se ignora, no
devuelve `false` y no se resuelve con un mensaje de UI.

## Las dos clases de `estado`

Toda entidad de dominio tiene `estado`, pero significa dos cosas distintas y
mezclarlas genera ambigüedad en revisión:

| Clase | Enum | Valores | Entidades |
|---|---|---|---|
| **Ciclo de vida** | `EstadoRegistro` | `activo`, `inactivo` | `personas`, `asesores`, `clientes`, `grupos`, `grupo_cliente`, `producto_financiero`, `tramos_credito` |
| **Estado de negocio** | Enum propio | El de su máquina | `prestamos`, `cuota_individual`, `pagos`, `detalles_pago`, `moras` |
| **Estado de hecho contable** | Enum propio | El de su registro | `movimiento_financiero`, `ajuste_deuda`, `separaciones_clientes`, `participaciones` |

`categorias` usa `EstadoCategoria` (`activa` / `inactiva`), no `EstadoRegistro`.
`documentos.estado = vigente` sigue como hueco declarado: falta decidir si es
ciclo de vida o reemplazo de evidencia.

`prestamo_historial` es la excepción documentada: append-only, sin `estado`, no
se edita ni se borra.

## Enums existentes

| Enum | Valores | Dueño |
|---|---|---|
| `EstadoPrestamo` | pendiente, observado, aprobado, firmado, activo, finalizado, rechazado, cancelado | `prestamos` |
| `EstadoCuota` | pendiente, pagada, vencida, cancelada | `cuota_individual` |
| `EstadoPago` | registrado, anulado | `pagos` |
| `EstadoDetallePago` | activo, anulado | `detalles_pago` |
| `EstadoMora` | pendiente, parcialmente_pagada, pagada, condonada, negociada | `moras` |
| `EstadoRegistro` | activo, inactivo | ciclo de vida y `tramos_credito` |
| `Elegibilidad` | apto, no_apto | `clientes` (atributo de crédito, no de ciclo de vida) |
| `OrigenPrestamo` | nuevo, retanqueo | `prestamos.origen` |
| `EstadoCategoria` | activa, inactiva | `categorias` |

`cuota_grupal` **no tiene enum ni tabla**: es la proyección de la vista
`v_cuotas_grupales`, con valores `pendiente`, `parcial`, `vencida`, `pagada`,
`cancelada`. `parcial` existe sólo en la proyección; no es un estado de
`cuota_individual`.

## Huecos declarados

Estas tablas tienen `estado` con valor por defecto pero **sin enum ni máquina
definida**. No se implementan hasta cerrar su semántica:

| Tabla | Default actual | Qué falta decidir |
|---|---|---|
| `participaciones` | `activa` | si es ciclo de vida (`EstadoRegistro`) o estado del contrato |
| `ajuste_deuda` | `aplicado` | si un ajuste se anula; hoy no hay transición de salida |
| `separaciones_clientes` | `registrada` | ciclo completo (diferido con E10) |
| `documentos` | `vigente` | reemplazo de evidencia: ¿estado o nueva fila? |
| `movimiento_financiero` | `registrado` | anulación con contrapartida frente a `estado = anulado` |

Mientras un valor no tenga enum, la UI no lo escribe: sólo lo fija el servicio.

## Derivado, no almacenado

| Valor | Dónde se calcula |
|---|---|
| `v_cuotas_grupales` (estado y saldos de la cuota grupal) | Vista SQL sobre `cuota_individual` + `detalles_pago` |
| Saldo de una cuota | `monto_total − sum(detalles activos)` |
| Número de integrantes de un grupo | `count(grupo_cliente where fecha_salida is null)` |
| Cartera de un asesor | Grupos y clientes con ese `asesor_id` (dueño actual, ADR 0007) |
| "En mora" de un préstamo | Existencia de cuota `vencida` con saldo |
| Saldo de caja | Suma de `movimiento_financiero` |

`cuota_individual.estado = vencida` es la única excepción materializada: se
guarda para reportes y la recalcula el proceso de mora. Ninguna pantalla la
escribe a mano.

## Mapa de contextos

| Página | Contexto (`app/Dominio`) | PRD |
|---|---|---|
| `prestamo.md` | `Prestamos` | `../prd/prestamos.md` |
| `cartera.md` | `Cartera` | `../prd/cartera.md` |
| `credito.md` | `Credito` | `../prd/credito.md` |
| `grupo.md`, `membresia.md` | `Grupos` | `../prd/grupos.md` |
| `producto.md` | `Credito` | `../prd/producto.md` |
| `cuota.md` | `Cuotas` | `../prd/cuotas.md` |
| `pago.md` | `Cobranza` | `../prd/cobranza.md` |
| `caja.md` | `Cobranza` | `../prd/cobranza.md` |
| `mora.md` | `Mora` | `../prd/mora.md` |
| `acceso.md` | `Acceso` | `../prd/acceso.md` |

Reportes y jefaturas no tienen página propia: son transversales y su PRD enlaza a
`cartera.md`, `pago.md`, `caja.md` y `mora.md` (`../prd/reportes.md`).
