# PRD — Cuotas

- **Dominio:** `Cuotas` (`cuota_individual`, proyección `v_cuotas_grupales`)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/cuotas.md` al abrir la primera rebanada
- **Reglas:** `../dominio/cuota.md`, `../dominio/prestamo.md`,
  `../dominio/pago.md`, `../dominio/mora.md`
- **ADR:** 0001, 0002, 0005

## 1. Problema

La cuota es la unidad de deuda y hoy no tiene ni generación ni lectura
confiable. Sin un cronograma exacto, el saldo del préstamo, la mora y la
recaudación se calculan sobre datos inconsistentes. El caso más caro es el
reparto: partir un monto en N cuotas y que la suma no cierre por un centavo
rompe la conciliación y la confianza del cliente.

## 2. Actores

| Actor | Alcance |
|---|---|
| sistema | Genera las cuotas al desembolsar; marca `vencida` |
| `Asesor` | Consulta cuotas de su cartera; cobra |
| `Jefe de creditos` | Consulta todo; condona (deja `cancelada`) |
| `Jefe de operaciones` | Consulta todo; cobra |

## 3. Alcance

**Dentro**

- Generación del cronograma al desembolsar, individual y grupal (R4.4, R5.3).
- Cálculo en céntimos con la última cuota absorbiendo el resto (ADR 0005).
- Estados `pendiente`, `vencida`, `pagada`, `cancelada` (R7.1 para `vencida`).
- Proyección `v_cuotas_grupales` de sólo lectura (R5.3).
- Condonación que deja la cuota `cancelada` (R6.3 / ajuste de deuda).
- Reapertura por anulación de pago (R6.3).

**Fuera**

- Registrar pagos y distribuirlos (PRD Cobranza).
- Calcular mora (PRD Mora).
- Editar importes de una cuota generada: prohibido.
- Estado `parcial` en la cuota individual: no existe.

## 4. Historias de usuario

- Como Jefe de operaciones, quiero que el desembolso genere todas las cuotas una
  sola vez, para que el préstamo nazca con su deuda completa.
- Como Asesor, quiero ver el saldo real de cada cuota de mi cartera, para cobrar
  sin calcular a mano.
- Como Asesor, quiero ver la cuota grupal como una lectura agregada, para no
  confundirla con una deuda propia del grupo.
- Como Jefe de créditos, quiero condonar una cuota y que quede `cancelada` con
  motivo, para cerrar el caso sin borrar evidencia.

## 5. Casos de uso

### CU-1 — Generar cronograma

- **Actor:** sistema, dentro del desembolso.
- **Precondiciones:** préstamo `firmado`; `numero_cuotas ≥ 1`; monto final > 0.
- **Flujo:** calcula capital e interés por cuota en céntimos; asigna
  `numero_cuota` 1..n sin huecos; la última absorbe el resto del capital; crea
  todas las filas en la transacción del desembolso.
- **Excepciones:** si el préstamo ya tiene cuotas, no genera de nuevo; si falla
  una fila, no queda ninguna.

### CU-2 — Consultar cuotas

- **Actor:** Asesor (su cartera), JC, JO.
- **Flujo:** lista por préstamo o por participación con `monto_total`, saldo,
  vencimiento y estado; el saldo es `monto_total − sum(detalles activos)`.
- **Excepciones:** un asesor no ve cuotas de otra cartera; el scope falla
  cerrado.

### CU-3 — Leer cuota grupal

- **Actor:** Asesor, JC, JO.
- **Flujo:** la pantalla lee `v_cuotas_grupales`; muestra estado agregado
  (`pendiente`, `parcial`, `vencida`, `pagada`, `cancelada`).
- **Excepciones:** no hay formulario de edición; cualquier intento de escribir la
  proyección es un defecto de implementación.

### CU-4 — Condonar una cuota

- **Actor:** JC.
- **Precondiciones:** cuota `pendiente` o `vencida`; `ajuste_deuda` con motivo y
  actor.
- **Flujo:** la cuota pasa a `cancelada`; el saldo de capital e interés se
  considera cerrado; no se borra la fila.
- **Excepciones:** cuota `pagada` → no se condona; sin ajuste → rechazo.

### CU-5 — Reabrir por reversión

- **Actor:** JC, con autorización.
- **Precondiciones:** pago anulado con contrapartida en caja.
- **Flujo:** la cuota vuelve a `pendiente` o `vencida` según la fecha; el saldo se
  restaura.
- **Excepciones:** nunca se edita el importe original; la reapertura es una
  consecuencia del pago anulado, no una acción de edición.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/cuota.md` §2–§4 y ADR 0005 §2.4–§2.6.

Invariantes que cubre esta entrega: `INV-CUO-1` a `INV-CUO-7` e `INV-PRE-5`.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R4.4 / R5.3 | El desembolso genera todas las cuotas en una transacción, una sola vez; `numero_cuota` va de 1 a n sin huecos; `sum(capital) = monto_final` exacto en céntimos |
| R5.3 | La cuota grupal se lee de la vista y nunca se escribe; sus estados son los de la proyección, no los de `cuota_individual` |
| R6.1 | Un pago descuenta del saldo de la cuota sin superar `monto_total`; el saldo se deriva de los detalles activos |
| R6.3 | Anular un pago devuelve la cuota a `pendiente` o `vencida` y restaura su saldo; no se edita el importe original |
| R7.1 | `vencida` sólo la fija el proceso de mora; la UI no la escribe |
| — | Condonar deja `cancelada` con `ajuste_deuda`, motivo y actor; nunca `delete()` |

## 8. Requisitos no funcionales

- Cálculo en céntimos enteros; ningún `float` en el dominio.
- Generación idempotente por préstamo.
- Índice por `participacion_id` y `fecha_vencimiento` para listados y mora.
- La vista `v_cuotas_grupales` se consulta con agregados, sin N+1.
- Importes inmutables después de generar: corrección por ajuste o reversión.

## 9. Dependencias

- ADR 0005 implementado: tasa en puntos porcentuales, período y método flat.
- R4.4 / R5.3 para generar; R6.1 para pagar; R6.3 para reabrir.
- R7.1 para `vencida`.
- `ajuste_deuda` con su semántica de anulación (hueco declarado).

## 10. Preguntas abiertas

1. Periodicidad exacta del recálculo de `vencida`: ¿job diario o al consultar?
2. `participaciones.estado` no tiene máquina definida; afecta el cierre de un
   préstamo grupal. ¿Se resuelve con R0.1?
3. ¿Se guarda una versión del cronograma cuando cambia `monto_final` en la firma,
   o se regenera y se pierde el anterior? Debe decidirse antes de R4.3.
