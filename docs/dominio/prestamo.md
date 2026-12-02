# Préstamo

> Fuente de la máquina de estados y las invariantes del préstamo. La decisión de
> modelado está en [ADR 0001](../adr/0001-modelo-de-prestamos.md); el esquema, en
> `docs/esquema.md`.

- **Tabla:** `prestamos`
- **Modelo:** `App\Models\Prestamo`
- **Enum:** `EstadoPrestamo`
- **Contexto:** `app/Dominio/Prestamos`

## 1. Identidad

- Exactamente un dueño: `grupo_id` o `cliente_id`, nunca ambos, nunca ninguno
  (`chk_prestamos_dueno`).
- `producto_financiero_id` obligatorio; copia `tasa_interes`, `tasa_mora`,
  `periodo_tasa_interes`, `tipo_calculo_interes` y `frecuencia_pago` del producto
  al crear.
- `origen` (`nuevo` / `retanqueo`) y `prestamo_origen_id` para trazabilidad. Un
  préstamo consolidado (`retanqueo`) apunta a su origen y éste no se consolida dos
  veces. Las reglas están en `credito.md` y ADR 0011.
- **Dueño actual y origen (ADR 0007).** `asesor_id` es el asesor a cargo hoy, no
  nulo; `asesor_origen_id` es una foto inmutable del asesor que lo originó. Al
  reasignar el cliente o el grupo se mueve `asesor_id` de los préstamos no
  terminales; `asesor_origen_id` no se toca. Un préstamo nuevo o paralelo usa el
  `asesor_id` actual del dueño.

## 2. Estados

**El estado indica de quién es la pelota.** Un estado sin dueño identificable no
es un estado, es un evento.

| Estado | La pelota la tiene | Qué espera | Sale con |
|---|---|---|---|
| `pendiente` | Jefe de créditos | primera revisión | aprobar / observar / rechazar / cancelar |
| `observado` | Asesor | corregir y reenviar | reenviar / rechazar |
| `aprobado` | Asesor | la reunión con el cliente o grupo | firmar / cancelar / cambio material |
| `firmado` | Jefe de operaciones | desembolso | desembolsar / cancelar |
| `activo` | Asesor | cobranza | última cuota pagada |
| `finalizado` | — | cerrado | — |
| `rechazado` | — | cerrado | — |
| `cancelado` | — | cerrado | — |

Roles del sistema: `super_admin`, `Asesor`, `Jefe de operaciones`, `Jefe de
creditos`. **No existe rol Cajero**: la cobranza la hace el asesor de la cartera;
JO y JC también pueden registrar pagos; el desembolso lo registra JO.

## 3. Transiciones

| # | Desde | Disparador | Hacia | Quién | Guarda |
|---|---|---|---|---|---|
| 1 | — | crear | `pendiente` | Asesor | producto vigente; integrantes entre `min` y `max`; monto en rango |
| 2 | `pendiente` | observar | `observado` | JC | observación no vacía |
| 3 | `pendiente` | aprobar | `aprobado` | JC | `monto_aprobado ≤ monto_solicitado`; cliente sin otro activo del mismo producto |
| 4 | `pendiente` | rechazar | `rechazado` | JC | motivo |
| 5 | `pendiente` | desiste | `cancelado` | Asesor o JC | motivo tipado |
| 6 | `observado` | reenviar | `pendiente` | Asesor | — |
| 7 | `observado` | rechazar | `rechazado` | JC | motivo |
| 8 | `aprobado` | baja `monto_final` | `aprobado` | Asesor | `monto_final ≤ monto_aprobado` |
| 8b | `aprobado` | baja `monto_aprobado` | `aprobado` | JC | no queda por debajo de un `monto_final` ya definido; si lo supera, se requiere nueva revisión, no un ajuste silencioso |
| 9 | `aprobado` | cambio material | `pendiente` | **sistema** | integrantes, plazo, frecuencia, producto, o suba de cualquier monto |
| 10 | `aprobado` | firmar | `firmado` | Asesor | evidencia completa; `monto_final` definido |
| 11 | `aprobado` | desiste | `cancelado` | Asesor o JC | motivo tipado |
| 12 | `firmado` | desembolsar | `activo` | JO | genera cuotas atómicas y asiento de egreso |
| 13 | `firmado` | no se concreta | `cancelado` | JC o Asesor | motivo tipado |
| 14 | `activo` | última cuota | `finalizado` | **sistema** | todas las cuotas en `pagada` o `cancelada` |

No existe `activo → cancelado`: una vez que salió el dinero, se revierte con
`ajuste_deuda`, no se cancela.

Una reversión de cobro puede reabrir deuda que parecía liquidada: `finalizado →
activo` es una corrección financiera excepcional, no una transición manual de
revisión. Requiere anular el comprobante con autorización, conservar el ingreso
original, registrar su contrapartida y guardar el historial. Un `delete()`
genérico no ejecuta ninguna de esas operaciones.

No existe el estado `corregido`: cuando el asesor corrige y reenvía, la pelota
vuelve al JC, y eso **es** `pendiente`. La historia de cuántas vueltas dio vive en
`prestamo_historial`.

Motivos tipados de cancelación: `desistio_cliente`, `grupo_disuelto`,
`no_cumple_requisitos`, `error_operativo`.

```mermaid
stateDiagram-v2
    direction LR
    [*] --> pendiente
    pendiente --> aprobado : JC aprueba
    pendiente --> observado : JC observa
    pendiente --> rechazado : JC rechaza
    pendiente --> cancelado : desiste
    observado --> pendiente : asesor reenvia
    observado --> rechazado : JC rechaza
    aprobado --> firmado : asesor firma
    aprobado --> pendiente : cambio material
    aprobado --> cancelado : desiste
    firmado --> activo : JO desembolsa
    firmado --> cancelado : no se concreta
    activo --> finalizado : ultima cuota
    finalizado --> [*]
    rechazado --> [*]
    cancelado --> [*]
```

## 4. La reunión ocurre en `aprobado`

Este detalle ordena todo el caso de uso: **`firmar` cierra la reunión, no la
comienza.**

```text
JC aprueba 5.000            -> aprobado
Reunión con el cliente:
  falta un integrante      -> quitar integrante   -> pendiente (revisa el JC)
  quieren 4.000            -> bajar monto_final   -> sigue aprobado
  quieren 6.000            -> subir monto         -> pendiente
  todos de acuerdo         -> fotos + firmas      -> firmado
JO desembolsa 4.000         -> activo
```

Así no existe el caso «faltó un integrante en `firmado`»: si falta alguien,
todavía se está en `aprobado`.

## 5. Los tres montos

```text
monto_solicitado    asesor, al crear
monto_aprobado      JC, ≤ solicitado
monto_final         asesor en la reunión, ≤ aprobado
```

**Regla monotónica: `monto_final ≤ monto_aprobado ≤ monto_solicitado`.**

Bajar es libre. Subir obliga a volver a `pendiente`, porque es una decisión
crediticia nueva. Si el JC ve que el monto pedido es excesivo, **no necesita
observar**: aprueba con un `monto_aprobado` menor.

`observado` queda reservado para lo que no es un número: falta documentación, el
grupo no llega al mínimo de integrantes, capacidad de pago dudosa.

## 6. Matriz de edición

| Campo | pendiente | observado | aprobado | firmado | activo |
|---|---|---|---|---|---|
| Integrantes | Asesor | Asesor | → `pendiente` | ✕ | ✕ |
| `monto_solicitado` | Asesor | Asesor | cambio material → `pendiente` | ✕ | ✕ |
| `monto_aprobado` | JC al aprobar | — | JC, sólo ↓ sin quedar debajo del final acordado | ✕ | ✕ |
| `monto_final` | — | — | Asesor, sólo ↓ | congelado | ✕ |
| Plazo / frecuencia / producto | Asesor | Asesor | → `pendiente` | ✕ | ✕ |
| Evidencia (fotos, cartilla) | — | — | Asesor, antes de firmar | sólo lectura | sólo lectura |
| Pagos | ✕ | ✕ | ✕ | ✕ | Asesor, JO, JC |

La transición a `pendiente` no la decide una persona: la dispara el sistema al
detectar un cambio material.

Al invalidar una aprobación, el servicio conserva su historia y limpia los
importes aprobados/finales que ya no correspondan; no puede mantener un
`monto_final` superior al aprobado mientras vuelve a revisión. La firma valida los
archivos previamente cargados en `aprobado`; no se exige cargar evidencia por
primera vez después de llegar a `firmado`.

## 7. Invariantes (nombres de test)

| ID | Regla | Test |
|---|---|---|
| INV-PRE-1 | `monto_final ≤ monto_aprobado ≤ monto_solicitado` | `prestamo_montos_son_monotonicos` |
| INV-PRE-2 | Participaciones dentro de `integrantes_min`/`max` del producto | `prestamo_grupal_respeta_integrantes_del_producto` |
| INV-PRE-3 | Un cliente no supera `max_prestamos_activos_por_cliente` del producto | `cliente_no_supera_prestamos_activos_por_producto` |
| INV-PRE-4 | No se firma sin evidencia; no se desembolsa sin `firmado` | `desembolso_requiere_firma` |
| INV-PRE-5 | Sólo `activo` genera cuotas, una sola vez | `desembolso_genera_cuotas_una_sola_vez` |
| INV-PRE-6 | En `activo` no se cancela | `prestamo_activo_no_se_cancela` |
| INV-PRE-7 | Cambio material devuelve a `pendiente` y limpia montos inválidos | `cambio_material_reabre_revision` |
| INV-PRE-8 | Toda transición escribe `prestamo_historial` con actor | `toda_transicion_deja_historial` |
| INV-PRE-9 | INV-PRE-3 se revalida al desembolsar bajo bloqueo | `desembolso_revalida_limite_por_cliente_con_lock` |
| INV-PRE-10 | No finaliza con mora en `pendiente` o `parcialmente_pagada` | `prestamo_no_finaliza_con_mora_abierta` |
| INV-PRE-11 | Un `retanqueo` exige `prestamo_origen_id` y ese origen se consolida una sola vez | `retanqueo_apunta_a_un_origen_unico` |
| INV-PRE-12 | `asesor_id` nunca es nulo y es el asesor actual del cliente o grupo | `prestamo_siempre_tiene_asesor_actual` |
| INV-PRE-13 | `asesor_origen_id` se fija al crear y no cambia | `prestamo_conserva_asesor_origen` |
| INV-PRE-14 | Un préstamo nuevo o paralelo usa el `asesor_id` actual del dueño; otro asesor se rechaza | `prestamo_nuevo_usa_asesor_actual` |

Las invariantes financieras de suma entre filas viven en `cuota.md`, `pago.md` y
`caja.md`: el total de un pago iguala la suma de sus detalles, los detalles
pertenecen al préstamo del pago y cada hecho de caja genera un movimiento una sola
vez.

## 8. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Crear, editar en `pendiente`/`observado` | ✓ | — | — | ✓ |
| Aprobar / observar / rechazar | — | ✓ | — | ✓ |
| Firmar | ✓ | — | — | ✓ |
| Desembolsar | — | — | ✓ | ✓ |
| Registrar pago en `activo` | ✓ | ✓ | ✓ | ✓ |

El asesor sólo sobre su cartera. JC y JO ven todo. La autorización se aplica en
el servicio, no sólo en el formulario. `prestamos.asesor_id` es la única columna
de dueño actual: no hay caída al asesor del grupo (ADR 0007). Los préstamos
terminales de un cliente reasignado se ven desde la ficha del cliente.

## 9. Derivado

| Valor | Cómo se obtiene |
|---|---|
| Saldo del préstamo | Suma de saldos de cuotas |
| Cuotas pagadas / total | `cuota_individual` |
| `finalizado` | Todas las cuotas `pagada` o `cancelada` **y** sin mora `pendiente` ni `parcialmente_pagada`, por sistema |
| Mora del préstamo | Ver `mora.md` |

## 10. Huecos abiertos

- Algoritmo de `tasa_interes`: **definido en ADR 0005**. Interés flat por
  período sobre `monto_final`, tasa en puntos porcentuales
  (`decimal(6,3)`), `periodo_tasa_interes` igual a `frecuencia_pago` en v1 y
  cálculo en céntimos con la última cuota absorbiendo el resto. La mora está en
  ADR 0003.
- Retanqueo: las reglas, guards y efecto en caja están en `credito.md` y ADR
  0004. La UI de la solicitud todavía no existe.
- Reapertura `finalizado → activo` por reversión: requiere anulación con
  autorización y contrapartida (ver `pago.md` / `caja.md`). Si el préstamo ya
  graduó al cliente, rige INV-CRE-12.
