# PRD — Producto financiero

- **Dominio:** `Credito` (`producto_financiero`)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/producto.md` al abrir R4.0
- **Reglas:** `../dominio/producto.md`, `../dominio/credito.md`,
  `../dominio/prestamo.md`
- **ADR:** 0001, 0005, 0009

## 1. Problema

Sin un catálogo administrable, R4.1 no tiene producto vigente que ofrecer. Hoy
los parámetros viven en el esquema y en la cabeza de quien configura, sin
pantalla, sin validación y sin métricas. Un `super_admin` no puede crear un
producto nuevo; un jefe no puede ver cuántos préstamos activos tiene cada
producto; un asesor no tiene un camino claro para solicitar con un producto
determinado.

## 2. Actores

| Actor | Alcance |
|---|---|
| `super_admin` | CRUD completo del catálogo |
| `Jefe de creditos` | Sólo lectura y métricas |
| `Jefe de operaciones` | Sólo lectura y métricas |
| `Asesor` | Sólo lectura; botón para solicitar con el producto preseleccionado |

Fuente: `../dominio/producto.md` §5.

## 3. Alcance

**Dentro**

- Listado de productos con estado, tipo y vigencia (R4.0).
- Alta, edición, activación e inactivación por `super_admin` (R4.0).
- Métricas por producto: préstamos activos, históricos y monto desembolsado
  (R4.0).
- Botón «Solicitar préstamo» para el Asesor, con el producto preseleccionado
  (R4.0).
- Dos productos semilla para pruebas: `IND-BASE` y `GRU-BASE` (R4.0).

**Fuera**

- Solicitud y desembolso del préstamo (R4.1–R4.4, R5.1–R5.3).
- Cálculo de interés y mora (ADR 0005 y ADR 0003).
- Versionado de condiciones por producto.
- Comisiones por producto.
- Borrado físico.

## 4. Historias de usuario

- Como `super_admin`, quiero crear un producto con sus tasas, plazos y límites,
  para habilitar una nueva oferta sin desplegar código.
- Como `super_admin`, quiero inactivar un producto sin borrarlo, para dejar de
  ofrecerlo conservando sus préstamos.
- Como Jefe de créditos, quiero ver cuántos préstamos activos e históricos tiene
  cada producto, para evaluar su uso.
- Como Asesor, quiero ver el catálogo y solicitar con el producto elegido, para
  no cargar a mano los parámetros.

## 5. Casos de uso

### CU-1 — Listar el catálogo

- **Actor:** todos los roles.
- **Flujo:** lista código, nombre, tipo, estado, vigencia y condiciones
  principales. El Asesor ve el botón de solicitud; JC/JO ven las métricas;
  `super_admin` ve las acciones de edición.
- **Excepciones:** sin rol autorizado → 403.

### CU-2 — Crear o editar producto

- **Actor:** `super_admin`.
- **Precondiciones:** `codigo` único; rangos coherentes; período igual a
  frecuencia en v1; método `flat`.
- **Flujo:** valida en el schema y en el servicio; guarda; el producto queda
  `activo`.
- **Excepciones:** código duplicado, rango invertido, período distinto de la
  frecuencia → rechazo. Un producto con préstamos no se borra.

### CU-3 — Inactivar o reactivar

- **Actor:** `super_admin`.
- **Flujo:** inactivar lo saca de las solicitudes nuevas; los préstamos
  existentes siguen. Reactivar lo vuelve a ofrecer si sus datos son válidos.
- **Excepciones:** inactivar no cancela préstamos; no hay borrado.

### CU-4 — Ver métricas

- **Actor:** JC, JO, `super_admin`.
- **Flujo:** muestra préstamos activos, históricos y monto desembolsado por
  producto, con una consulta agregada.
- **Excepciones:** el Asesor no ve métricas globales.

### CU-5 — Solicitar con producto preseleccionado

- **Actor:** Asesor (su cartera).
- **Precondiciones:** producto activo y vigente; cliente elegible.
- **Flujo:** el botón abre la solicitud de R4.1 o R5.1 con el producto ya
  elegido; no crea el préstamo.
- **Excepciones:** producto inactivo o fuera de vigencia → botón deshabilitado
  con el motivo visible.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/producto.md` §2–§5.

Invariantes que cubre esta entrega: `INV-PRO-1` a `INV-PRO-10`.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R4.0 | `super_admin` crea, edita, activa e inactiva productos; `codigo` es único; las validaciones de rangos, período y método se aplican en el schema y en el servicio |
| R4.0 | Un producto inactivo o fuera de vigencia no se ofrece para solicitudes nuevas; los préstamos existentes no se alteran |
| R4.0 | JC/JO ven préstamos activos, históricos y monto desembolsado por producto en una sola consulta agregada, sin N+1 |
| R4.0 | El Asesor ve el catálogo con el botón «Solicitar préstamo»; el botón abre R4.1/R5.1 con el producto preseleccionado y no crea el préstamo |
| R4.0 | `migrate:fresh --seed` deja `IND-BASE` y `GRU-BASE` activos y usables; no hay borrado físico |

## 8. Requisitos no funcionales

- Policy por acción: `viewAny`, `view`, `create`, `update`; sólo `super_admin`
  escribe.
- Sin borrado físico: `delete()` prohibido; se usa `estado`.
- Métricas derivadas en SQL; prohibido un contador persistido.
- Dinero en céntimos en el dominio; strings sólo en el borde.
- Importes y tasas con `numeric()` y `step` en el schema.
- Sin N+1 en el listado con métricas.

## 9. Dependencias

- ADR 0009 (estado y vigencia).
- ADR 0005 (`periodo_tasa_interes`, `tipo_calculo_interes`).
- R11.1 para tramos, si el producto los referencia.
- R4.1 / R5.1 para el botón de solicitud.

## 10. Preguntas abiertas

1. Tasas y plazos comerciales definitivos: los semilla son de prueba.
2. ¿Se audita quién cambió una tasa? Hoy no hay columnas de actor.
3. ¿Un producto puede cambiar de `tipo` (individual ↔ grupal) si ya tiene
   préstamos? Propuesta: no; se inactiva y se crea otro.
