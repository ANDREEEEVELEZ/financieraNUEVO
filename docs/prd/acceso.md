# PRD — Acceso

- **Dominio:** `Acceso` (roles, policies, scope de cartera, auditoría)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/acceso.md` al abrir R9.1
- **Reglas:** `../dominio/acceso.md`
- **ADR:** 0001, 0002, 0006

## 1. Problema

Ocultar un botón no autoriza. Hoy no hay una garantía verificable de que cada
resource y cada acción tenga policy, ni de que el alcance de fila se aplique en
el servicio y no sólo en la pantalla. Un asesor puede terminar viendo cartera
ajena por una URL directa, y un hecho financiero puede quedar sin actor. La
auditoría existe en el esquema, pero no está expuesta donde se necesita.

## 2. Actores

| Actor | Alcance |
|---|---|
| `super_admin` | Todo; pasa por policy, no por bypass |
| `Asesor` | Su cartera: grupos, clientes, préstamos, cobros |
| `Jefe de operaciones` | Desembolso, cobros, lectura global |
| `Jefe de creditos` | Aprobación, condonación, reversión, lectura global |

No existe rol `Cajero`. Fuente: `../dominio/acceso.md` §1.

## 3. Alcance

**Dentro**

- Policy por resource y por acción crítica (R9.1).
- Scope de cartera `visiblePorUsuario()` fail-closed en todo listado y consulta
  (R9.1).
- Revalidación de autorización en el servicio, no sólo en el formulario (R9.1).
- Historial del préstamo con actor y motivo (R9.2).
- Actores visibles en pagos, ajustes, movimientos y evidencias (R9.2).
- Prohibiciones verificables de `../dominio/acceso.md` §5.

**Fuera**

- Doble factor y política de expiración de sesión: no definidos.
- Registro de accesos denegados: requeriría tabla nueva y ADR.
- Matriz fina de permisos por acción para todos los resources: se completa
  rebanada por rebanada.
- `audit_logs` con hash-chain.

## 4. Historias de usuario

- Como `super_admin`, quiero que mi acceso pase por la misma policy que el resto,
  para que un cambio de permisos no deje un agujero.
- Como Asesor, quiero que una URL de otro asesor me devuelva 403 o 404, para que
  no pueda leer cartera ajena ni por accidente.
- Como Jefe de créditos, quiero ver quién aprobó, observó o revirtió, para
  responder por cada decisión.
- Como auditor, quiero que el historial del préstamo sea append-only, para que no
  se pueda reescribir el pasado.

## 5. Casos de uso

### CU-1 — Autorizar una acción

- **Actor:** cualquier usuario autenticado.
- **Flujo:** la policy evalúa rol y alcance de fila; el servicio repite la
  verificación antes de ejecutar; un rechazo es excepción de autorización, no un
  booleano silencioso.
- **Excepciones:** sin rol → 403; sin asesor asociado → el scope devuelve vacío,
  no «todo».

### CU-2 — Listar con alcance

- **Actor:** Asesor, JC, JO.
- **Flujo:** todo listado aplica `visiblePorUsuario()`; el asesor ve sólo su
  cartera; JC y JO ven todo.
- **Excepciones:** un scope mal aplicado se detecta con un test que crea dos
  asesores y verifica que el primero no ve al segundo.

### CU-3 — Ver historial

- **Actor:** JC, JO, Asesor (su cartera).
- **Flujo:** el detalle del préstamo muestra cada transición con `desde`, `hacia`,
  actor, motivo y fecha.
- **Excepciones:** el historial no se edita ni se borra; no tiene `estado`.

### CU-4 — Ver actores de un hecho

- **Actor:** JC, JO.
- **Flujo:** pagos, ajustes, movimientos y documentos muestran quién los registró
  o subió.
- **Excepciones:** el actor de un hecho registrado no se reescribe; un cambio de
  responsable es un hecho nuevo.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/acceso.md` §2–§6.

Invariantes relacionadas: `INV-PRE-8` (toda transición deja historial),
`INV-PAG-7` (actor obligatorio en pagos), `INV-CAJ-6` (actor del asiento). No hay
`INV-ACC-*` numerados todavía; si se crean, su dueño es esta página.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R9.1 | Cada resource y cada acción crítica tiene policy; `super_admin` pasa por policy; el alcance de fila se revalida en el servicio; un asesor recibe 403/404 al acceder por URL a otro asesor; el scope sin rol o sin asesor devuelve vacío |
| R9.1 | Un formulario que oculta el botón no reemplaza la autorización: se prueba la acción directa al servicio y también se rechaza |
| R9.2 | El detalle del préstamo muestra el historial completo con actor y motivo; pagos, ajustes y movimientos muestran su actor; el historial no se puede editar ni borrar |
| R9.2 | Las prohibiciones de `../dominio/acceso.md` §5 no aparecen en el diff: sin `$guarded = []`, sin `delete()` de dominio, sin SQL interpolado, sin `{!! !!}` con datos de usuario |

## 8. Requisitos no funcionales

- Autorización en dos niveles: capacidad (policy) y alcance de fila (scope +
  servicio).
- Un test por cada policy crítica y un test de scope fail-closed por recurso.
- Rate limit en login y en acciones de dinero.
- Datos personales sólo en ficha y con permiso.
- Sin N+1 en listados con scope.

## 9. Dependencias

- Resources de Cartera, Grupos, Préstamos, Cobranza y Mora para tener qué
  autorizar.
- Shield configurado con los cuatro roles.
- R0.1 (vocabulario de estados) no bloquea, pero conviene cerrarlo antes de
  escribir policies que comparen estados.

## 10. Preguntas abiertas

1. La matriz fina por acción no está escrita. ¿Se completa con cada rebanada o se
   redacta una matriz completa antes de R9.1?
2. ¿Se requiere doble factor para jefaturas y `super_admin`?
3. ¿Hace falta auditar accesos denegados? Si sí, es tabla nueva con ADR.
4. ¿La anulación de pago es sólo JC o también JO? Afecta la policy de R6.3.
