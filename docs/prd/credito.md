# PRD — Crédito

- **Dominio:** `Credito` (elegibilidad, ciclo, tramos, graduación, retanqueo)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/credito.md` al abrir R11.1
- **Reglas:** `../dominio/credito.md`, `../dominio/prestamo.md`,
  `../dominio/cartera.md`
- **ADR:** 0001, 0003, 0004, 0005

## 1. Problema

Hoy la decisión de a quién prestar y cuánto vive en la cabeza del asesor. No hay
un atributo que separe «está en cartera» de «puede recibir crédito nuevo» ni de
«cuánto puede recibir». Sin esa separación, un cliente castigado sigue pidiendo
préstamos, un buen pagador no sube de monto y el tramo se aplica a mano. Tampoco
existe una regla repetible para consolidar deuda: el retanqueo se resuelve caso
por caso, sin guards ni trazabilidad.

## 2. Actores

| Actor | Alcance |
|---|---|
| `Asesor` | Ve el ciclo y tramo del cliente; solicita préstamo o retanqueo |
| `Jefe de creditos` | Marca `apto` / `no_apto` con motivo; aprueba el retanqueo |
| `Jefe de operaciones` | Marca `apto` / `no_apto` con motivo; desembolsa |
| `super_admin` | Administra tramos |
| sistema | Graduación, castigo y reingreso por job |

Fuente: `../dominio/credito.md` §7.

## 3. Alcance

**Dentro**

- Separar `clientes.estado`, `elegibilidad` y `ciclo` (R11.1).
- Catálogo `tramos_credito` con rango de monto y umbrales de graduación (R11.1).
- Combo de monto de la solicitud generado desde el tramo, de 100 en 100 (R11.1).
- Graduación G1–G4 al cierre del préstamo, evaluada una sola vez (R11.2).
- Castigo por condonación o negociación y reingreso a ciclo 1 (R11.3).
- Solicitud y desembolso de retanqueo con sus guards (R12.1–R12.2).

**Fuera**

- Scoring automático o buró de crédito.
- Separación de moroso y rescate (E10).
- Conversión de tasa entre períodos (ADR 0005).
- Administración de productos financieros: ver pregunta 1 del PRD Préstamos.

## 4. Historias de usuario

- Como Asesor, quiero ver el tramo del cliente y elegir sólo montos válidos, para
  no enviar una solicitud que va a ser rechazada.
- Como Jefe de créditos, quiero marcar a un cliente `no_apto` con motivo, para
  frenar crédito nuevo sin sacarlo de la cobranza.
- Como Jefe de créditos, quiero que el ciclo suba sólo si el cliente cumplió las
  cuatro reglas de pago, para que la graduación no sea discrecional.
- Como Jefe de operaciones, quiero que el castigo se cumpla solo y devuelva al
  cliente a ciclo 1, para no mantener castigos eternos por olvido.
- Como Asesor, quiero consolidar las últimas cuotas de un préstamo con un
  retanqueo, para recuperar al cliente sin perder trazabilidad.

## 5. Casos de uso

### CU-1 — Consultar elegibilidad y tramo

- **Actor:** Asesor, JC, JO.
- **Flujo:** la ficha muestra `estado`, `elegibilidad`, `ciclo`, rango del tramo y
  motivo del último cambio de elegibilidad.
- **Excepciones:** cliente sin tramo activo para su ciclo → se muestra el ciclo y
  se bloquea la solicitud, con el motivo visible.

### CU-2 — Marcar `no_apto` o `apto`

- **Actor:** JC, JO.
- **Precondiciones:** motivo obligatorio; actor identificado.
- **Flujo:** cambia `elegibilidad`; registra actor, motivo y fecha; no toca
  `estado` ni `ciclo` salvo el reinicio explícito a 1.
- **Excepciones:** sin motivo → rechazo en el schema y en el servicio.

### CU-3 — Graduar al cierre

- **Actor:** sistema, al pasar el préstamo a `finalizado`.
- **Precondiciones:** préstamo cerrado sin mora abierta.
- **Flujo:** evalúa G1–G4 contra el tramo del ciclo; si las cuatro son
  verdaderas y el tramo siguiente está activo, sube el ciclo; guarda
  `ciclo_evaluado`, `graduo` y `evaluado_en`.
- **Excepciones:** `evaluado_en` ya existe → no se reevalúa. Tramo siguiente
  inactivo → el ciclo no sube y queda registrado.

### CU-4 — Castigo y reingreso

- **Actor:** sistema.
- **Precondiciones:** condonación o negociación registrada (ADR 0003).
- **Flujo:** marca `no_apto`; al pagarse el acuerdo fija `castigo_hasta`; el job
  diario devuelve a `apto` con ciclo 1 cuando la fecha se cumple.
- **Excepciones:** acuerdo impago al vencer el castigo → no reingresa.

### CU-5 — Solicitar retanqueo

- **Actor:** Asesor (su cartera).
- **Precondiciones:** producto con `permite_retanqueo`; origen `activo`, mismo
  tipo y dueño; todas las cuotas pagadas salvo las últimas N; sin mora abierta
  salvo permiso; cliente `apto` y dentro de su tramo.
- **Flujo:** crea el préstamo `origen = retanqueo` con `prestamo_origen_id` y N
  cuotas finales; el monto cubre el saldo consolidado y deja neto positivo.
- **Excepciones:** origen ya consolidado, N fuera de rango, neto ≤ 0, cliente
  fuera de tramo o mora abierta sin permiso → rechazo de dominio.

### CU-6 — Desembolsar retanqueo

- **Actor:** JO.
- **Flujo:** en una transacción genera cuotas nuevas sobre `monto_final`, registra
  el pago de consolidación en el origen, crea los dos movimientos espejo de caja
  y cierra el origen.
- **Excepciones:** si falla un asiento, no queda ninguna parte aplicada.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/credito.md` §2–§6.

Invariantes que cubre esta entrega: `INV-CRE-1` a `INV-CRE-12`.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R11.1 | `estado`, `elegibilidad` y `ciclo` son atributos separados; existe tramo activo para el ciclo; el combo de la solicitud ofrece los montos del tramo de 100 en 100; JC/JO cambian elegibilidad con motivo y actor; un cliente sin tramo no puede solicitar |
| R11.2 | Al cerrar el préstamo se evalúan G1–G4 una sola vez; se guardan `ciclo_evaluado`, `graduo` y `evaluado_en`; con una regla falsa el ciclo no sube; con `evaluado_en` no se reevalúa; el ciclo nunca baja por mal pago |
| R11.3 | Condonación o negociación deja al cliente `no_apto`; al pagar el acuerdo se fija `castigo_hasta`; el job devuelve a `apto` con ciclo 1 al cumplirse; el cliente castigado sigue en cartera y sigue pagando |
| R12.1 | El retanqueo exige todos los guards de ADR 0011; guarda origen y N; el monto cubre el saldo consolidado y el neto es > 0; un origen no se consolida dos veces; JC aprueba y JO desembolsa |
| R12.2 | El desembolso consolida en una transacción: cuotas nuevas, pago de consolidación, egreso e ingreso espejo y cierre del origen; la mora no se consolida; si falla un paso, no queda nada aplicado |

## 8. Requisitos no funcionales

- Evaluación de graduación y castigo idempotente: un job repetido no sube dos
  ciclos ni reinicia dos veces.
- Tramos administrables por `super_admin` con policy; no se editan por seeder en
  producción.
- El combo de montos se genera desde el tramo, nunca desde una lista hardcodeada
  en la vista.
- Cambios de elegibilidad y ciclo quedan auditados con actor, motivo y fecha.
- Sin N+1 al listar clientes con su tramo.

## 9. Dependencias

- Delta de esquema de ADR 0003/0004/0005: `tramos_credito`, `elegibilidad`,
  `ciclo` numérico, `periodo_tasa_interes`, `tipo_calculo_interes`,
  `ajuste_deuda.mora_id`.
- Seeder de `tramos_credito` desde `config/credito.php`.
- R4.4 y R5.3 para tener un préstamo que cerrar y graduar.
- R7.1 para que G4 («sin mora abierta») tenga datos.
- R6.1 para que el retanqueo registre el pago de consolidación.

## 10. Preguntas abiertas

1. **Doble graduación:** un cliente con dos préstamos activos puede subir dos
   ciclos al cerrar ambos. ¿Se acepta o se agrega una ventana por período?
2. El castigo corre desde el pago del acuerdo. ¿Se mantiene si el acuerdo se paga
   en partes?
3. ¿Una condonación menor, con pago casi total, también castiga?
4. E10 sigue sin decisión: separación de moroso y responsabilidad grupal.
