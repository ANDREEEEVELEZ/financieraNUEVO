# PRD — Préstamos

- **Dominio:** `Prestamos` (préstamo individual y grupal)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/prestamos.md` al abrir R4.1
- **Reglas:** `../dominio/prestamo.md`, `../dominio/credito.md`,
  `../dominio/cuota.md`, `../dominio/membresia.md`
- **ADR:** 0001, 0002, 0004, 0005

## 1. Problema

El préstamo es el hecho central del negocio y hoy no tiene un flujo ejecutable:
no se puede crear una solicitud, revisarla, firmarla ni desembolsarla desde la
aplicación. La máquina de estados está en `docs/dominio/prestamo.md`, pero sin pantallas ni
servicios que la respeten. El riesgo concreto es desembolsar dos veces, generar
cuotas sobre un préstamo no firmado o aprobar un monto mayor al solicitado.

## 2. Actores

| Actor | Alcance |
|---|---|
| `Asesor` | Crea y edita solicitudes de su cartera; firma |
| `Jefe de creditos` | Aprueba, observa y rechaza |
| `Jefe de operaciones` | Desembolsa |
| `super_admin` | Todo, con policy |

Fuente: `../dominio/prestamo.md` §5 y `../dominio/acceso.md` §1–§2.

## 3. Alcance

**Dentro**

- Solicitud individual en `pendiente` con producto, monto, plazo y cronograma
  visible (R4.1).
- Revisión del JC: aprobar con monto menor, observar con texto, rechazar con
  motivo (R4.2).
- Reunión y firma con evidencia obligatoria (R4.3).
- Desembolso individual con generación única de cuotas y egreso de caja (R4.4).
- Solicitud grupal con participaciones por integrante (R5.1).
- Revisión y firma grupal (R5.2).
- Desembolso grupal con cuotas por participación (R5.3).

**Fuera**

- Cálculo del interés y del cronograma: lo define ADR 0005 y lo implementa el
  servicio de cuotas. Este PRD lo consume, no lo redefine.
- Retanqueo (PRD Crédito, R12.1–R12.2).
- Administración de productos financieros: ver pregunta 1.
- Cobranza y mora posteriores al desembolso.

## 4. Historias de usuario

- Como Asesor, quiero crear una solicitud y ver el cronograma antes de enviarla,
  para negociar con el cliente con números reales.
- Como Jefe de créditos, quiero aprobar por un monto menor y observar con texto,
  para ajustar el riesgo sin perder la solicitud.
- Como Asesor, quiero firmar sólo con evidencia adjunta, para que el desembolso
  tenga respaldo.
- Como Jefe de operaciones, quiero desembolsar una sola vez y que las cuotas se
  generen en la misma operación, para no dejar deuda sin asiento.
- Como Asesor, quiero repartir el monto grupal entre integrantes y que la suma
  cierre exacto, para que cada uno responda por su parte.

## 5. Casos de uso

### CU-1 — Crear solicitud individual

- **Actor:** Asesor (su cartera).
- **Precondiciones:** cliente activo, `apto` y con tramo activo; producto
  vigente; monto dentro del tramo y del producto; plazo dentro del rango.
- **Flujo:** crea el préstamo en `pendiente` con dueño `cliente_id`; copia tasa,
  período, método y frecuencia del producto; calcula y muestra el cronograma.
- **Excepciones:** monto fuera de tramo, producto vencido, cliente `no_apto` o
  préstamo activo por encima del límite → rechazo de dominio.

### CU-2 — Revisar solicitud

- **Actor:** JC.
- **Precondiciones:** préstamo en `pendiente` u `observado`.
- **Flujo:** aprobar fija `monto_aprobado ≤ monto_solicitado`; observar exige
  texto y deja la pelota en el Asesor; rechazar exige motivo y es terminal.
- **Excepciones:** transición desde otro estado → rechazo; falta de motivo →
  rechazo en schema y servicio.

### CU-3 — Firmar

- **Actor:** Asesor.
- **Precondiciones:** préstamo `aprobado`; evidencia adjunta.
- **Flujo:** fija `monto_final ≤ monto_aprobado` y pasa a `firmado`. Bajar el
  monto es libre; subirlo reabre la revisión y vuelve a `pendiente`.
- **Excepciones:** sin evidencia → rechazo. Un cambio material limpia montos
  inválidos y deja historial.

### CU-4 — Desembolsar individual

- **Actor:** JO.
- **Precondiciones:** préstamo `firmado`; límite por cliente revalidado bajo
  lock; producto vigente.
- **Flujo:** en una transacción pasa a `activo`, genera todas las cuotas una sola
  vez y registra el egreso de caja.
- **Excepciones:** doble desembolso, límite excedido o fallo de caja → no queda
  ninguna parte aplicada.

### CU-5 — Crear solicitud grupal

- **Actor:** Asesor (su cartera), JC.
- **Precondiciones:** grupo activo con integrantes dentro del rango del producto;
  cada participación dentro del tramo de su integrante; suma de participaciones
  igual al monto solicitado.
- **Flujo:** crea el préstamo con dueño `grupo_id` y una participación por
  integrante; muestra el cronograma agregado.
- **Excepciones:** suma distinta al monto, integrante fuera de tramo o grupo con
  préstamo no terminal → rechazo.

### CU-6 — Firmar y desembolsar grupal

- **Actor:** Asesor firma; JO desembolsa.
- **Flujo:** mismas guardas que CU-3 y CU-4 sobre el préstamo del grupo; el
  desembolso genera cuotas por participación, no una cuota por grupo.
- **Excepciones:** la cuota grupal es una vista de sólo lectura; escribirla
  directamente es un defecto.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/prestamo.md` §3–§4 y
`../dominio/credito.md` §4–§5.

Invariantes que cubre esta entrega: `INV-PRE-1` a `INV-PRE-11`, `INV-CRE-2` y
`INV-CRE-12`. `INV-PRE-1` y `INV-PRE-4` son las de mayor riesgo.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R4.1 | La solicitud queda en `pendiente` con producto vigente, monto dentro del tramo y plazo en cuotas; el cronograma se calcula en céntimos y se muestra; un monto fuera de rango se rechaza antes de guardar |
| R4.2 | Aprobar exige `monto_aprobado ≤ monto_solicitado`; observar exige texto; rechazar exige motivo; cada transición escribe `prestamo_historial` con actor |
| R4.3 | No se firma sin evidencia; `monto_final ≤ monto_aprobado`; bajarlo no reabre y subirlo vuelve a `pendiente`; el cambio material deja historial |
| R4.4 | Sólo JO desembolsa desde `firmado`; las cuotas se generan una sola vez en la misma transacción que el egreso; el límite por cliente se revalida con lock; un segundo desembolso se rechaza |
| R5.1 | La solicitud grupal reparte el monto en participaciones; cada una respeta el tramo de su integrante; la suma es exactamente el monto solicitado; el grupo no tiene otro préstamo no terminal |
| R5.2 | La revisión y firma grupal aplican las mismas reglas que R4.2/R4.3 sobre el préstamo del grupo |
| R5.3 | El desembolso grupal genera cuotas por participación; la cuota grupal se lee de `v_cuotas_grupales`; no existe escritura directa sobre la cuota grupal |

## 8. Requisitos no funcionales

- Toda transición valida en el servicio, no sólo en el botón de Filament.
- Desembolso y firma son idempotentes: repetir la acción no duplica cuotas ni
  asientos.
- Bloqueo por cliente en el desembolso para `INV-PRE-3` / `INV-PRE-9`.
- Evidencia en `storage/app`, servida por controlador con MIME y tamaño
  validados.
- Importes en céntimos en el dominio; strings sólo en schema, JSON y UI.
- Sin N+1 en el listado de préstamos con su saldo y estado.

## 9. Dependencias

- R4.0: catálogo de productos administrable y dos productos semilla (ADR 0009).
- R11.1: tramo y elegibilidad del cliente.
- Servicio de cronograma de ADR 0005.
- R1.x asesores, R2.x clientes y R3.x grupos.
- R6.2 para el asiento de egreso; R6.1 para el pago de retanqueo si aplica.
- Esquema con `periodo_tasa_interes` y `tipo_calculo_interes` (ADR 0005).

## 10. Preguntas abiertas

1. ¿La evidencia de firma es un archivo por préstamo o varios? `documentos` tiene
   `estado = vigente`, pero el reemplazo de evidencia sigue como hueco declarado.
2. ¿El cronograma se recalcula si el Asesor baja `monto_final` en la firma? Debe
   recalcularse, pero falta decidir si se guarda una versión anterior.

La administración de productos quedó resuelta: `R4.0`, con dos productos semilla
y CRUD de `super_admin` (PRD `producto.md`, ADR 0009).
