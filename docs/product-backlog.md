# Product backlog — EC

Sistema de préstamos grupales e individuales. Laravel 12 + Filament 3.3 + MySQL 8.4.

> **Este archivo es el roadmap, no el tablero.** Define épicas, orden y
> dependencias. El estado de ejecución vive por dominio en `docs/backlog/`, y el
> alcance y los criterios de aceptación en `docs/prd/`.
>
> | Dominio | PRD | Tablero |
> |---|---|---|
> | Cartera | `prd/cartera.md` | `backlog/cartera.md` |
> | Grupos | `prd/grupos.md` | `backlog/grupos.md` |
> | Crédito | `prd/credito.md` | al abrir R11.1 |
> | Producto financiero | `prd/producto.md` | al abrir R4.0 |
> | Préstamos | `prd/prestamos.md` | al abrir R4.1 |
> | Cuotas | `prd/cuotas.md` | al abrir R4.4 |
> | Cobranza (incluye Caja) | `prd/cobranza.md` | al abrir R6.1 |
> | Mora | `prd/mora.md` | al abrir R7.1 |
> | Acceso | `prd/acceso.md` | al abrir R9.1 |
> | Reportes | `prd/reportes.md` | al abrir R8.1 |
>
> Los tableros se crean cuando se abre la primera rebanada del dominio; el PRD
> ya existe. E0/R0.1 es una decisión transversal sin PRD.

## Estado de partida

| Pieza | Estado |
|---|---|
| Esquema base (`docs/esquema.md`; decisión en ADR 0001, enmendada por 0003, 0004, 0005, 0007, 0008 y 0009) | ✅ 18 tablas + vista commiteadas (`45c7e72`) y revisadas; el objetivo es 19 tablas y el delta de crédito, cartera y productos está pendiente de migración |
| Identidad y retiro lógico (nivel datos) | ✅ commiteado (`4f3f114`) y revisado |
| Arquitectura de tres zonas | ✅ ADR 0002 |
| Reglas de dominio | ✅ `docs/dominio/` |
| Integración de negocio (préstamos, cobranza, mora) | ❌ pendiente |
| Aplicación ejecutable sobre el esquema nuevo | ❌ pendiente |

El trabajo previo de integración (151 archivos en el índice) **no es un commit
pendiente**: es cantera. Cada rebanada toma de ahí lo que necesita y descarta el
resto.

## Cómo se corta

- Una **épica** es un contexto del negocio, no una capa técnica.
- Una **rebanada** es una función visible de punta a punta: modelo → dominio →
  servicio → policy → ruta → vista → tests.
- Una rebanada = una sesión = un work-unit commit de ~400 líneas autoradas.
- Criterio de terminado: **la pantalla se usa con datos reales** después de
  `migrate:fresh --seed`. El conteo de tests no es criterio.
- Toda rebanada cita su página de `docs/dominio/` y los IDs `INV-*` que cubre.
  Si un `INV-*` no tiene dueño en ninguna rebanada, es una regla muerta: se
  elimina o se agenda.

## Épicas y rebanadas

### E0 — Cimientos de flujo (transversal, primera)

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R0.1 | Vocabulario único de estados | Decidir y documentar si `vigente`/`aplicado`/`registrada` son estados de negocio o ciclo de vida; sin cambios de schema hasta aprobación. `producto_financiero` ya quedó resuelto (`activo`/`inactivo` + vigencia derivada, ADR 0009) |

### E1 — Cartera y asesores

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R1.1 | Panel/lista de asesores con su cartera y clientes | Un JC ve todos los asesores, su número de grupos, integrantes y estado; un asesor ve sólo lo propio; sin DNI en el listado |
| R1.2 | Alta y edición de asesor con cuenta y rol | Crear asesor crea persona + asesor + usuario con rol `Asesor`; límites de nombre/correo; rechazo si el DNI existe |
| R1.3 | Retiro de asesor con invariante | No se inactiva un asesor con grupos ni con clientes de préstamos no terminales; el rechazo se muestra en la UI y se puede invocar desde el servicio |

### E2 — Clientes

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R2.1 | Alta y edición de cliente | Persona + cliente en una transacción; asesor obligatorio; DNI único; validación en schema |
| R2.2 | Cambio de asesor con regla de grupo | Se rechaza mientras exista membresía vigente; se permite con sólo historial; mueve los préstamos no terminales y conserva `asesor_origen_id`; reasignar el grupo actualiza integrantes |
| R2.3 | Retiro lógico de cliente | Ficha de baja con motivo; deja de aparecer en selectores; historial intacto |

### E3 — Grupos

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R3.1 | Creación de grupo con integrantes y líder | Respeta mín/max del producto; exactamente un líder; asesor asignado; falla completa si un integrante no es válido |
| R3.2 | Gestión de integrantes | Alta, baja y baja por lote transaccionales; no se remueve al líder con integrantes; bloqueo por préstamo no terminal |
| R3.3 | Transferencia entre grupos | Autoriza origen **y** destino; cierra membresía y crea la nueva; conserva historial |
| R3.4 | Retiro de grupo | Retiro cierra membresías y es terminal; no hay reactivación. Volver exige un grupo nuevo |

### E4 — Préstamo individual

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R4.0 | Administración de productos financieros | `super_admin` crea, edita e inactiva productos; JC/JO ven préstamos activos e históricos; el Asesor ve el catálogo con botón de solicitud; `IND-BASE` y `GRU-BASE` quedan sembrados |
| R4.1 | Solicitud en `pendiente` | Producto vigente, monto en rango, plazo en cuotas, cronograma calculado y mostrado |
| R4.2 | Revisión del JC | Aprobar con `monto_aprobado` menor, observar con texto, rechazar con motivo; cada transición deja historial |
| R4.3 | Reunión y firma | `monto_final ≤ aprobado`; bajar es libre, subir reabre; evidencia adjunta obligatoria |
| R4.4 | Desembolso | Sólo JO desde `firmado`; genera cuotas una sola vez; revalida límite por cliente con lock; asiento de egreso |

### E5 — Préstamo grupal

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R5.1 | Solicitud grupal con participaciones | Reparte el monto entre integrantes; respeta mín/max; suma de participaciones = monto solicitado |
| R5.2 | Revisión y firma grupal | Mismas reglas que R4.2/R4.3 sobre el préstamo del grupo |
| R5.3 | Desembolso y cuotas por integrante | Cuotas por participación; la cuota grupal se lee de la vista, no se escribe |

### E6 — Cobranza

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R6.1 | Registrar cobro y distribuirlo | Suma de detalles = monto; no excede saldo; `codigo_operacion` único; transacción local; actor registrado |
| R6.2 | Asiento de caja y conciliación | Un movimiento por hecho, en la misma transacción; conciliación cobranza vs. caja por período |
| R6.3 | Anulación y reversión | Pago anulado conserva el original, genera contrapartida y reabre la deuda; requiere autorización |

### E7 — Mora

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R7.1 | Cálculo de vencidas y devengo | Proceso idempotente: marca `vencida` con saldo y devenga mora una vez por día y cuota |
| R7.2 | Vista y reporte de mora | Mora por asesor, por grupo y por antigüedad; `dias_recuperacion` como umbral de reporte |

### E8 — Reportes y jefaturas

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R8.1 | Panel de jefaturas | Cartera, recaudación y mora del período, con datos reales y sin N+1 |
| R8.2 | Exportaciones | Export de cartera y cobranza con permisos de jefatura |

### E9 — Accesos y auditoría

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R9.1 | Matriz de roles por recurso | Cada resource y acción tiene policy; `super_admin` pasa por policy, no por bypass |
| R9.2 | Historial y actores visibles | El detalle de préstamo muestra su historial con actor y motivo; los hechos muestran quién los registró |

### E11 — Política de crédito (elegibilidad, ciclo y tramos)

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R11.1 | Elegibilidad y tramos de ciclo | `clientes.estado` y `elegibilidad` separados; `ciclo` numérico con tramo activo; el combo de la solicitud ofrece los montos del tramo de 100 en 100; JC/JO marcan `no_apto` con motivo y actor |
| R11.2 | Graduación al cierre | Al cerrar un préstamo se evalúan G1–G4 una sola vez; se guardan `ciclo_evaluado`, `graduo` y `evaluado_en`; sin las cuatro, el ciclo no sube |
| R11.3 | Castigo y reingreso | Condonación o negociación marca `no_apto`; al pagar el acuerdo se fija `castigo_hasta`; el job devuelve a `apto` con ciclo 1 |

### E12 — Retanqueo

| ID | Rebanada | Criterio de aceptación |
|---|---|---|
| R12.1 | Solicitud de retanqueo | `origen = retanqueo` con préstamo origen y N cuotas finales; guards de ADR 0011; aprueba JC y desembolsa JO |
| R12.2 | Desembolso que consolida | Una transacción: cuotas nuevas, pago de consolidación, dos movimientos espejo y cierre del origen; el neto es positivo |

### E10 — Diferido (no se planifica todavía)

Separación de deuda y rescate de buenos pagadores. Requiere reglas propias de
responsabilidad sobre la deuda grupal. No entra en E1–E9.

## Orden de ejecución

```text
R0.1 -> R1.1 -> R1.2 -> R1.3 -> R2.1 -> R2.2 -> R2.3 -> R11.1
     -> R3.1 -> R3.2 -> R3.3 -> R3.4
     -> R4.0 -> R4.1 -> R4.2 -> R4.3 -> R4.4
     -> R5.1 -> R5.2 -> R5.3
     -> R6.1 -> R6.2 -> R6.3
     -> R7.1 -> R7.2
     -> R11.2 -> R11.3 -> R12.1 -> R12.2
     -> R8.1 -> R8.2 -> R9.1 -> R9.2
```

La razón del orden es de dependencia: no hay cobranza sin cuotas, no hay cuotas
sin desembolso, no hay préstamo sin grupo o cliente, no hay grupo sin cartera.

## Definition of Done (por rebanada)

1. Pantalla o comando usable con datos reales tras `migrate:fresh --seed`.
2. Invariantes de `docs/dominio/` cubiertas por tests con su nombre `INV-*`.
3. Policy aplicada y verificada; alcance de fila probado.
4. Migración de `app/Services` a `app/Aplicacion` si la rebanada lo toca.
5. `vendor/bin/pint --dirty` limpio y suite completa en el borde de la rebanada.
6. Doc de la rebanada actualizado y commit convencional en español.

## Reglas de operación

- Una rebanada por sesión. Cerrar la sesión al pasar ~100k de contexto.
- Focused tests durante la iteración; suite completa sólo al cerrar la rebanada.
- No reintentar un commit con los mismos bytes: si el hook rechaza, se corrige o
  se convierte en advisory.
- Un hallazgo nuevo que exceda el alcance acordado se documenta y se agenda; no
  se convierte en ronda extra automática.
