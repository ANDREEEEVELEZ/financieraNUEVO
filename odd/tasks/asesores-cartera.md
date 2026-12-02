# Asesores y cartera

Rama: `feat/asesores-cartera`, creada desde `feat/schema-baseline` en `45ac759`
(baseline de 19 tablas cerrado, con la suite en verde). La integración en
`desarrollo` es una decisión posterior, no parte de esta rebanada. Entrega:
cadena local autorizada; sin push, PR ni merge. Runner: Pest sobre MySQL
`financiera_pruebas`. Backlog: `R1.1`.

> El índice quedó limpio: la integración del baseline se commiteó por unidad
> funcional en `832b130`, `b2d8e86`, `9627407` y `4d14275`, con la suite en
> verde. Este es el primer pack del flujo nuevo.

## Pack de contexto

```text
Leer:
  docs/prd/cartera.md §5 CU-1 y §7 fila R1.1
  docs/backlog/cartera.md
  docs/dominio/cartera.md §2–§5
  docs/dominio/acceso.md §1, §2, §6
  app/Models/Asesor.php, app/Models/Grupo.php, app/Models/Cliente.php
  app/Filament/Dashboard/Resources/AsesorResource.php (si existe)

No leer:
  docs/dominio/mora.md, cuota.md, pago.md, caja.md
  docs/adr/0003, 0004, 0005, 0008, 0009
  app/Services/* de cobranza y préstamos
  tests de mora y pagos

Decisiones:
  ADR 0002 — zonas; el servicio de lectura va en app/Aplicacion/Cartera
  ADR 0004 — ciclo y elegibilidad quedan fuera de esta rebanada
  AGENTS.md — una rebanada, un en_curso, estado en el mismo commit
  ADR 0007 — dueño actual y origen; la cartera se mide por asesor_id
  INV-CAR-1..12 — docs/dominio/cartera.md
  INV-ACC-* — docs/dominio/acceso.md

Estado:
  rama: feat/asesores-cartera desde 45ac759
  código: T1–T4 entregados; servicio, pantalla, policy y tests
  siguiente: T5 — cierre (suite completa, tablero y commit)

Handoff:
  (sin sesiones previas en el flujo nuevo)
```

## Specs

- **S1 — Panel de asesores.** Propuesta aceptada: «primera rebanada = panel/lista
  de asesores con su cartera y clientes». Aceptación: una pantalla real, con
  datos reales tras `migrate:fresh --seed`, que liste asesores con su código,
  estado, cantidad de grupos actuales e integrantes actuales.
- **S2 — Alcance por rol.** «Un JC ve todos los asesores, su número de grupos,
  integrantes y estado; un asesor ve sólo lo propio». Aceptación: el asesor no
  ve filas ajenas; el acceso directo por URL a otro asesor responde 403 o 404.
- **S3 — Sin datos personales en listado.** Regla de `docs/dominio/acceso.md` §6.
  Aceptación: el listado no muestra DNI, celular ni correo; la ficha sí, con
  permiso.
- **S4 — Rendimiento.** Aceptación: la pantalla no ejecuta una consulta por fila;
  el número de consultas no crece con la cantidad de asesores.
- **S5 — Autorización en el servicio.** Aceptación: la consulta usada por la
  pantalla falla cerrado (vacío) sin rol autorizado o sin asesor asociado, y ese
  comportamiento se prueba sin pasar por Filament.

## Tasks

| Task | Specs | Ruta | Resultado esperado |
|---|---|---|---|
| T1 — Índices y consulta base | S1, S4 | inline | Revisar índices de `asesores`, `grupos`, `grupo_cliente`; sin migración nueva salvo que falte un índice de `where`/`orderBy` |
| T2 — Servicio de lectura | S1, S2, S5 | inline | Consulta con agregados en `app/Aplicacion/Cartera`, reutilizando `visiblePorUsuario()`; sin N+1 |
| T3 — Pantalla | S1, S2, S3 | inline | Table de Filament con columnas tipadas, filtros por estado y búsqueda por nombre/código |
| T4 — Tests | S2, S3, S4, S5 | inline | Scope fail-closed, 403/404 por URL, ausencia de datos personales, consultas acotadas |
| T5 — Cierre | todas | inline | Pint, focused, suite completa, doc y commit convencional |

## Evidencia

`Risk: item 2` (autorización y alcance de fila). High-risk: la rebanada define
quién ve qué en la cartera.

## Log

- L1 — 2026-11-18, usuario: «Realiza el adr, dominio, backlog y rebanada
  (feature de cada backlog), saber que sigue en el plan». Se entregan ADR 0002,
  `docs/dominio/`, `docs/product-backlog.md` y este documento.
- L2 — 2026-11-18: el trabajo previo de cartera (151 archivos en el índice) se
  trató como cantera mientras la integración seguía sin commit. El índice se
  cerró por unidad funcional y pasó la suite completa: R1.1 arranca del árbol
  limpio y reutiliza esas piezas como código entregado, no como borrador.

- L3 — 2026-12-01: T1 sin migración nueva (`asesores.estado`, `fecha_ingreso`,
  `codigo_asesor` único; `grupo_cliente(grupo_id, fecha_salida)` ya existen).
  T2 entrega `Asesor::scopeVisiblePorUsuario()` y `AsesorCarteraQuery` con
  agregados por subconsulta. La suite del servicio cubre fail-closed, alcance
  por rol, integrantes vigentes y número de consultas constante.

- L4 — 2026-12-01: T3 adapta `AsesorResource` a la consulta de cartera; la
  tabla muestra código, nombre, grupos e integrantes vigentes, y deja DNI,
  celular y correo sólo en la ficha. T4 cubre alcance por rol en la tabla,
  ausencia de datos personales, 404 por URL ajena y 403 en la ficha propia.
  Dos tests de `CarPersonalResourcesTest` afirmaban el contrato anterior
  (catálogo negado al asesor y DNI en el listado) y se reescribieron.

- L5 — 2026-12-01: `CarteraDemoSeeder` deja una cartera sintética tras
  `migrate:fresh --seed` (asesor ASR-0001, un grupo, tres integrantes) y da
  `super_admin` al operador de demo, para que S1 se pueda verificar con datos
  reales. Sin datos personales reales.
