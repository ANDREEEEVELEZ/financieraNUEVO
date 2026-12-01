# ADR 0007 — Cartera: dueño actual, origen y reasignación

- **Estado:** aceptado
- **Fecha:** 2026-11-28
- **Enmienda:** ADR 0001 (DER de `clientes`, `grupos` y `prestamos`).
- **Ámbito:** asignación de asesores, cartera y propiedad del préstamo. No cambia
  la elegibilidad ni el ciclo (ADR 0004).

## Decisión en una línea

Cada entidad tiene **un dueño actual** (`asesor_id`) y **un origen inmutable**
(`creado_por_id` en cliente y grupo, `asesor_origen_id` en préstamo); reasignar
mueve los préstamos **no terminales** y un asesor con deuda pendiente no se
retira sin reasignar antes.

## 1. Contexto

El DER objetivo de ADR 0001 no incluye `clientes.asesor_id`; la migración legacy
lo tiene nullable. `prestamos.asesor_id` es nullable y la autorización cae al
asesor del grupo cuando falta. No hay regla escrita para reasignar un cliente o
un grupo, ni actor que registre el cambio.

El negocio sí tiene una regla clara: un asesor no puede tener dos préstamos
paralelos con asesores distintos para el mismo cliente. Si el cliente cambia de
asesor, la deuda abierta cambia con él. Un asesor tampoco puede retirarse
dejando deuda pendiente sin entregar la cartera.

## 2. Decisiones

### 2.1 Un solo dueño actual por entidad

| Entidad | Dueño actual | Origen inmutable | Auditoría del alta |
|---|---|---|---|
| `clientes` | `asesor_id` NOT NULL | — | `creado_por_id` NOT NULL |
| `grupos` | `asesor_id` NOT NULL | — | `creado_por_id` NOT NULL |
| `prestamos` | `asesor_id` NOT NULL | `asesor_origen_id` NOT NULL | — |

`asesor_id` es el asesor **a cargo hoy**. Es la columna que usan el scope de
cartera, las policies, la cobranza y los reportes de cartera actual.

`asesor_origen_id` es una foto: se copia al crear el préstamo y **nunca** cambia.
Responde «quién lo originó» para comisiones y BI, aunque el préstamo haya pasado
a otro asesor.

`creado_por_id` es el actor del alta, no el dueño. Responde «quién lo registró».
En un cliente creado por un Asesor, apunta a su `user`; en uno creado por JC,
apunta al usuario de JC.

### 2.2 Fechas y actor de la última reasignación

`clientes` y `grupos` agregan:

- `asesor_desde` (`date`, NOT NULL): desde cuándo rige el asesor actual.
- `asesor_asignado_por_id` (`FK users`, nullable): quién hizo la última
  reasignación. Nulo cuando nunca se reasignó.

No se agrega una tabla pivote `cliente_asesor` ni `grupo_asesor`. Un pivote es
para N:M; acá hay **un asesor a la vez**. El historial completo de asignaciones
es una tabla de períodos (`desde` / `hasta`), y se agrega con su propio ADR sólo
si BI lo pide. Hoy alcanza con dueño actual + origen + última reasignación.

### 2.3 Reglas de reasignación

| Caso | Regla |
|---|---|
| Cliente individual | Se reasigna el cliente; se actualizan sus préstamos no terminales |
| Cliente en grupo | No se reasigna individualmente: se reasigna el grupo (INV-CAR-3) |
| Grupo | Se actualiza el grupo, sus integrantes actuales y los préstamos no terminales del grupo |
| Préstamo terminal | Conserva el asesor que lo cerró; no se mueve |
| Préstamo nuevo o paralelo | Se crea con el `asesor_id` actual del dueño; otro asesor se rechaza |
| Retiro de asesor | Bloqueado si tiene grupos o clientes con préstamos no terminales; primero se reasigna |

**No terminal** = `pendiente`, `observado`, `aprobado`, `firmado`, `activo`.

La reasignación es una transacción: actualiza dueño, `asesor_desde`,
`asesor_asignado_por_id` y los préstamos no terminales. Si falla una parte, no
queda nada aplicado. `asesor_origen_id` no se toca.

### 2.4 Autorización del préstamo

`prestamos.asesor_id` es la única columna de dueño actual. Se elimina la caída al
asesor del grupo: el préstamo siempre tiene asesor. El scope
`visiblePorUsuario()` usa `prestamos.asesor_id` sin `orWhere`.

Los préstamos terminales de un cliente reasignado se ven desde la ficha del
cliente, con la policy del cliente, no desde el listado del asesor.

## 3. Cambios de esquema

Se edita la migración original; no se agrega un parche.

| Tabla | Cambio |
|---|---|
| `clientes` | `asesor_id` NOT NULL; `creado_por_id` FK users NOT NULL; `asesor_desde` date NOT NULL; `asesor_asignado_por_id` FK users nullable |
| `grupos` | `creado_por_id` FK users NOT NULL; `asesor_desde` date NOT NULL; `asesor_asignado_por_id` FK users nullable |
| `prestamos` | `asesor_id` NOT NULL; `asesor_origen_id` FK asesores NOT NULL |

Todas las FK con `restrictOnDelete`. No se agregan tablas: el baseline sigue en
19 tablas de dominio.

## 4. Consecuencias

- Un cliente no puede tener dos préstamos abiertos con asesores distintos.
- La cartera actual se mide por `asesor_id`; la cartera originada, por
  `asesor_origen_id`. Los dos números pueden diferir y es correcto.
- Un asesor con deuda pendiente no se retira: la guarda es de dominio, no de UI.
- La reasignación deja rastro de actor y fecha. El historial completo queda
  diferido; si se pide, se resuelve con tabla de períodos y ADR propio.
- `clientes.asesor_id` deja de ser nullable; R2.1 se desbloquea.

## 5. Fuera de alcance

- Historial completo de asignaciones.
- Comisiones por origen.
- Reasignación masiva por lote.
- Separación de moroso (E10).

## 6. Huecos abiertos

- ¿BI necesita el historial completo o alcanza con la última reasignación?
- ¿La reasignación de un grupo debe registrar un motivo obligatorio? Hoy se
  registra actor y fecha, no motivo.
