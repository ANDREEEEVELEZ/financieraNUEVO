# PRD — Cartera

- **Dominio:** `Cartera` (personas, asesores, clientes)
- **Backlog:** `../backlog/cartera.md`
- **Reglas:** `../dominio/cartera.md`, `../dominio/credito.md`,
  `../dominio/acceso.md`
- **ADR:** 0001, 0002, 0004, 0006

## 1. Problema

El panel no permite responder con datos reales quién tiene qué cartera. Un Jefe
de créditos necesita ver a todos los asesores con su carga; un asesor debe ver
sólo la propia. Además, el alta y el retiro de asesores y clientes tienen reglas
que hoy no se pueden ejercer desde la pantalla: un asesor con grupos no debe
poder retirarse, y un cliente con membresía vigente no debe cambiar de asesor.

## 2. Actores

| Actor | Alcance |
|---|---|
| `super_admin` | Todo; es el único que administra asesores |
| `Jefe de creditos` | Toda la cartera, alta y edición de clientes |
| `Asesor` | Sólo su cartera: sus grupos, sus clientes |
| `Jefe de operaciones` | Lectura global; no administra cartera |

La matriz completa está en `../dominio/acceso.md` §1–§2.

## 3. Alcance

**Dentro**

- Panel de asesores con estado, grupos actuales e integrantes actuales.
- Alta y edición de asesor: persona + asesor + cuenta con rol `Asesor`.
- Retiro de asesor con la guarda de grupos y deuda pendiente.
- Alta y edición de cliente: persona + cliente en una transacción, con
  `creado_por_id` y `asesor_desde`.
- Cambio de asesor con la regla de membresía vigente y traspaso de préstamos no
  terminales.
- Retiro lógico de cliente con motivo.

**Fuera**

- Elegibilidad y ciclo de crédito (`R11.1`).
- Préstamos, cobranza, mora y reportes de jefaturas.
- Separación de deuda y rescate (`E10`).
- Scoring.

## 4. Historias de usuario

- Como Jefe de créditos, quiero ver todos los asesores con su número de grupos e
  integrantes para detectar cargas desbalanceadas.
- Como Asesor, quiero ver sólo mi cartera para trabajar sin ruido ajeno.
- Como `super_admin`, quiero dar de alta un asesor con su cuenta y rol en una
  sola operación para que pueda entrar el mismo día.
- Como `super_admin`, quiero que el sistema me impida retirar un asesor con
  grupos asignados para no dejar cartera huérfana.
- Como Asesor, quiero dar de alta un cliente con su DNI validado para empezar a
  operar sin duplicados.
- Como Jefe de créditos, quiero cambiar un cliente de asesor sólo si no tiene
  membresía vigente para no romper la relación con el grupo.

## 5. Casos de uso

### CU-1 — Ver cartera de asesores

- **Actor:** JC, Asesor, JO (lectura).
- **Disparador:** abre el listado de asesores.
- **Precondiciones:** sesión con rol autorizado.
- **Flujo:** lista asesores con código, estado, grupos actuales e integrantes
  actuales. El asesor ve sólo su fila. Sin DNI, celular ni correo.
- **Excepciones:** sin rol o sin asesor asociado, el listado queda vacío (scope
  fail-closed), no muestra todo.

### CU-2 — Alta de asesor

- **Actor:** `super_admin`.
- **Precondiciones:** DNI y correo libres; persona no duplicada.
- **Flujo:** crea persona, asesor y usuario con rol `Asesor` en una transacción;
  asigna código de asesor. La contraseña inicial es el DNI y la cuenta nace con
  `must_change_password`; el primer inicio exige cambiarla (ADR 0012).
- **Excepciones:** DNI o correo existente → rechazo con mensaje, sin filas a
  medias.

### CU-3 — Retiro de asesor

- **Actor:** `super_admin`.
- **Precondiciones:** el asesor no tiene grupos asignados ni clientes con
  préstamos no terminales.
- **Flujo:** pasa el asesor a `inactivo`; conserva historial.
- **Excepciones:** tiene grupos o deuda pendiente → rechazo de dominio, visible
  en la UI y reproducible desde el servicio. Primero se reasigna la cartera.

### CU-4 — Alta y edición de cliente

- **Actor:** Asesor (su cartera), JC.
- **Precondiciones:** persona con DNI único; asesor asignado.
- **Flujo:** crea persona y cliente en una transacción; valida DNI, nombres y
  contacto en el schema.
- **Excepciones:** DNI duplicado → rechazo; asesor no autorizado → rechazo.

### CU-5 — Cambio de asesor de cliente

- **Actor:** Asesor (su cartera), JC.
- **Precondiciones:** el cliente no tiene membresía vigente; el asesor destino
  está activo.
- **Flujo:** actualiza `asesor_id`, `asesor_desde` y `asesor_asignado_por_id`;
  mueve `prestamos.asesor_id` de los préstamos no terminales del cliente. Si el
  cambio es por grupo, reasigna el grupo y actualiza a sus integrantes actuales.
  `asesor_origen_id` no se toca.
- **Excepciones:** membresía vigente → rechazo; destino no autorizado → rechazo;
  un préstamo terminal conserva al asesor que lo cerró.

### CU-6 — Retiro lógico de cliente

- **Actor:** Asesor, JC.
- **Precondiciones:** sin préstamo no terminal y sin membresía vigente.
- **Flujo:** pasa el cliente a `inactivo` con motivo; deja de aparecer en
  selectores nuevos; el historial sigue visible.
- **Excepciones:** tiene préstamo activo o membresía → rechazo.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/cartera.md` §2–§5 y
`../dominio/credito.md` §2. Invariantes que cubre esta entrega:
`INV-CAR-1` a `INV-CAR-12`.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R1.1 | Un JC ve todos los asesores con grupos e integrantes; un asesor ve sólo el propio; el acceso por URL a otro asesor da 403/404; el listado no muestra datos personales; el número de consultas no crece con la cantidad de asesores |
| R1.2 | Crear asesor crea persona, asesor y usuario con rol `Asesor`; DNI o correo duplicado se rechaza; no quedan filas a medias |
| R1.3 | Un asesor con grupos o con clientes de préstamos no terminales no se inactiva; el rechazo se ve en la UI y se puede invocar desde el servicio |
| R1.4 | El alta emite contraseña inicial = DNI con bandera de cambio obligatorio; toda ruta del panel redirige al cambio hasta renovarla; el login es por correo |
| R2.1 | Persona y cliente se crean en una transacción; `asesor_id` NOT NULL; `creado_por_id` y `asesor_desde` fijados; DNI único; validación en el schema |
| R2.2 | Cambio de asesor bloqueado con membresía vigente; permitido con sólo historial; mueve los préstamos no terminales y deja intacto `asesor_origen_id`; reasignar el grupo actualiza integrantes |
| R2.3 | Retiro con motivo; desaparece de selectores; historial intacto; bloqueado con préstamo no terminal |

## 8. Requisitos no funcionales

- Autorización en policy **y** en el servicio; el scope de cartera falla cerrado.
- `clientes.asesor_id` y `grupos.asesor_id` son NOT NULL; el alta sin asesor se
  rechaza en el servicio, no sólo en la UI.
- La reasignación es una transacción: dueño, fecha, actor y préstamos no
  terminales; si falla una parte, no queda nada aplicado.
- Sin N+1 en el panel: agregados en una consulta, no una por fila.
- Datos personales sólo en la ficha, nunca en listados.
- Tests Pest con `RefreshDatabase`; los invariantes llevan su nombre `INV-*`.

## 9. Dependencias

- Esquema P0 y retiro lógico P1 (`4f3f114`).
- `R11.1` para elegibilidad y ciclo: **no bloquea** R1.1–R2.3.
- ADR 0002 (zonas) y ADR 0007 (dueño actual y reasignación).

## 10. Preguntas abiertas

1. ¿El panel cuenta sólo grupos activos? Propuesta: sí; el historial se ve en la
   ficha del asesor.
2. ¿BI necesita el historial completo de asignaciones o alcanza con el dueño
   actual, `asesor_desde` y `asesor_asignado_por_id`? El historial completo es
   una tabla de períodos con su ADR (ADR 0007 §6).
