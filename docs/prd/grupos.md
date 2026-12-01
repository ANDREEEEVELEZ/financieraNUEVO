# PRD — Grupos

- **Dominio:** `Grupos` (`grupo`, `grupo_cliente`)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/grupos.md` al abrir R3.1
- **Reglas:** `../dominio/grupo.md`, `../dominio/membresia.md`,
  `../dominio/cartera.md`, `../dominio/credito.md`
- **ADR:** 0001, 0002, 0004, 0006

## 1. Problema

El préstamo grupal se apoya en un grupo real: integrantes vigentes, un líder y un
asesor responsable. Hoy no hay pantalla para componer ese grupo ni para mover
integrantes sin romper la historia. Un cambio hecho a mano deja membresías
duplicadas, grupos sin líder o deuda apuntando al grupo equivocado. Además, un
grupo retirado se confunde con uno pausado y se intenta reactivar, cuando la
regla es terminal.

## 2. Actores

| Actor | Alcance |
|---|---|
| `Asesor` | Grupos de su cartera: crear, editar, mover integrantes, retirar |
| `Jefe de creditos` | Todos los grupos |
| `Jefe de operaciones` | Sólo lectura |
| `super_admin` | Todo, con policy |

La matriz está en `../dominio/acceso.md` §1–§2 y `../dominio/grupo.md` §5.

## 3. Alcance

**Dentro**

- Crear grupo con asesor, integrantes y exactamente un líder (R3.1).
- Alta, baja y baja por lote de integrantes, transaccionales (R3.2).
- Transferencia de integrante entre grupos con autorización de origen y destino
  (R3.3).
- Retiro terminal del grupo con cierre de membresías (R3.4).
- Cambio de asesor del grupo.

**Fuera**

- Solicitud y desembolso del préstamo grupal (PRD Préstamos).
- Separación de un moroso y rescate (E10, diferido).
- Scoring o calificación automática del grupo.
- Reactivación de un grupo retirado: no existe.

## 4. Historias de usuario

- Como Asesor, quiero crear un grupo eligiendo integrantes de mi cartera y un
  líder, para que el préstamo grupal tenga un responsable claro.
- Como Asesor, quiero dar de alta y de baja integrantes sin perder el historial,
  para corregir la composición sin borrar evidencia.
- Como Asesor, quiero mover un integrante a otro grupo sólo si tengo permiso
  sobre ambos, para no operar cartera ajena.
- Como Jefe de créditos, quiero retirar un grupo y que sus membresías se cierren,
  para que no quede operando un grupo que ya no existe.
- Como cualquiera con acceso, quiero que el sistema me impida tocar integrantes
  mientras hay un préstamo no terminal, para no alterar una deuda en curso.

## 5. Casos de uso

### CU-1 — Crear grupo

- **Actor:** Asesor (su cartera), JC.
- **Disparador:** alta de grupo.
- **Precondiciones:** asesor activo; integrantes existentes, activos y sin grupo
  vigente; producto con rango de integrantes si el grupo nace de una solicitud.
- **Flujo:** valida integrantes y rango; exige exactamente un líder; crea el
  grupo y las membresías con `fecha_ingreso` en una transacción.
- **Excepciones:** integrante inválido, duplicado o ya vigente en otro grupo →
  rechazo total, sin filas a medias. Sin líder o con dos → rechazo.

### CU-2 — Gestionar integrantes

- **Actor:** Asesor (su cartera), JC.
- **Precondiciones:** grupo `activo`; sin préstamo en `pendiente`, `observado`,
  `aprobado`, `firmado` o `activo`.
- **Flujo:** alta crea membresía nueva; baja fija `fecha_salida` y `estado =
  inactivo`; la baja por lote corre en una transacción.
- **Excepciones:** quitar al líder con integrantes restantes → rechazo; dejar el
  grupo sin integrantes → el grupo se inactiva, no queda activo vacío; préstamo
  no terminal → rechazo.

### CU-3 — Transferir integrante

- **Actor:** Asesor con permiso sobre origen y destino, JC.
- **Precondiciones:** grupos activos; integrante con membresía vigente; sin
  préstamo no terminal en ninguno de los dos.
- **Flujo:** cierra la membresía de origen y crea una nueva en destino, en una
  transacción; conserva la fila cerrada.
- **Excepciones:** destino inactivo o no autorizado → rechazo; integrante es
  líder con integrantes restantes → rechazo.

### CU-4 — Retirar grupo

- **Actor:** Asesor (su cartera), JC.
- **Precondiciones:** sin préstamo no terminal.
- **Flujo:** pasa el grupo a `inactivo`, cierra todas las membresías vigentes con
  `fecha_salida`.
- **Excepciones:** préstamo no terminal → rechazo. El retiro es terminal: no hay
  vuelta a `activo`.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/grupo.md` §3–§4 y
`../dominio/membresia.md` §3–§4.

Invariantes que cubre esta entrega: `INV-GRU-1` a `INV-GRU-7` y `INV-MEM-1` a
`INV-MEM-8`. `INV-MEM-7` y el bloqueo mutuo con E10 quedan explícitamente fuera
hasta que E10 se decida.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R3.1 | Crear grupo exige asesor, integrantes válidos y exactamente un líder; respeta mín/max del producto; si un integrante falla, no queda ninguna fila |
| R3.2 | Alta y baja (individual y por lote) son transaccionales; no se quita al líder con integrantes; con préstamo no terminal se rechaza; el historial previo sigue visible |
| R3.3 | Transferencia autoriza origen **y** destino; cierra la membresía de origen y crea la de destino en una transacción; un destino no autorizado da 403, no 500 |
| R3.4 | Retirar cierra membresías con fecha y deja el grupo `inactivo`; no se reactiva; volver exige grupo nuevo; el grupo inactivo no aparece en selectores de préstamo |

## 8. Requisitos no funcionales

- Toda operación de membresía en una transacción; `lockForUpdate` por cliente y
  grupo para que dos altas simultáneas no violen `INV-MEM-1`.
- Autorización en policy y en el servicio; scope de cartera fail-closed.
- Sin borrados físicos: `delete()` y `detach()` prohibidos sobre membresías.
- La pantalla de integrantes no ejecuta una consulta por fila.
- Datos personales sólo en la ficha; el listado de integrantes muestra nombre y
  rol, no DNI.

## 9. Dependencias

- R1.1–R2.1: asesores y clientes existen y son seleccionables.
- Producto financiero con `integrantes_min` / `integrantes_max` para R3.1 cuando
  el grupo nace de una solicitud.
- Delta de esquema de ADR 0004 sólo si R3.1 valida el tramo del integrante; el
  rango de integrantes ya está en el producto.

## 10. Preguntas abiertas

1. `INV-MEM-1` no tiene restricción en base de datos. ¿Se agrega un índice único
   parcial por cliente con membresía vigente, o se queda sólo en el servicio con
   lock?
2. Retirar un grupo con cuotas impagas: hoy lo bloquea el préstamo no terminal.
   ¿Qué pasa con la cobranza posterior al retiro? Diferido con E10.
3. `calificacion`: ¿sigue manual o se deriva de la mora del grupo?
