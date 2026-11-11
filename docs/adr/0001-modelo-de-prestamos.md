# ADR 0001 — Modelo de datos y ciclo de vida del préstamo

- **Estado:** aceptado
- **Fecha:** 2026-11-11
- **Rama:** `desarrollo`
- **Sustituye:** el esquema de `main` (35 migraciones más parches `ALTER`) y el de `Antigravity`

## Decisión en una línea

Una sola tabla `prestamos` con `tipo` y un dueño exclusivo (`grupo_id` **o** `cliente_id`, garantizado por `CHECK`), cuotas atómicas por cliente, libros separados para el hecho del pago y su distribución, `producto_financiero` como catálogo versionado por vigencia, y un ciclo de vida de **8 estados** donde cada estado dice **de quién es la pelota**.

## 1. Contexto

El esquema de `main` no puede soportar el negocio:

| Problema | Evidencia |
|---|---|
| No existe la cuota atómica por cliente | `cuota_individual` no existe; solo `cuotas_grupales` |
| El dinero es texto | `prestamos.monto_prestado_total`, `pagos.monto_pagado` son `string` |
| El desembolso no tiene puerta | nada asigna `prestamo.estado = 'Activo'`; salta de `Aprobado` a `Finalizado` |
| Estados con casing mezclado | 71 `'pendiente'` vs 45 `'Pendiente'`; comparaciones frágiles |
| El pago apunta a una cuota grupal | `pagos.cuota_grupal_id` impide pagar a varios clientes con un código de operación |
| La regla 4–6 integrantes no se valida | solo un contador `numero_integrantes` escrito a mano |
| 35 migraciones con parches encadenados | no hay forma de leer el esquema final en un archivo |

`Antigravity` resolvió parte de esto con 157 archivos de test y 3513 archivos totales para 2–3 features. No se replica: este ADR define el **mínimo suficiente** y se implementa con un baseline limpio.

## 2. Decisiones

### 2.1 Un préstamo, una tabla

`prestamos` lleva `tipo` (`grupal` | `individual`) y un dueño exclusivo:

```text
grupo_id    NOT NULL  ->  tipo = 'grupal'     AND cliente_id IS NULL
cliente_id  NOT NULL  ->  tipo = 'individual' AND grupo_id   IS NULL
```

La exclusividad la hace cumplir el motor con un `CHECK`, no el código:

```sql
CONSTRAINT chk_prestamo_dueno CHECK (
  (tipo = 'grupal'     AND grupo_id IS NOT NULL AND cliente_id IS NULL) OR
  (tipo = 'individual' AND grupo_id IS NULL     AND cliente_id IS NOT NULL)
)
```

**Alternativa descartada:** dos tablas `prestamo_grupal` / `prestamo_individual`. Transferir una cuota entre préstamos pasaría a ser una migración de datos con dos esquemas vivos. Con una tabla es un `UPDATE` de `prestamo_id`.

### 2.2 La cuota individual es la unidad de deuda

`cuota_individual` cuelga de `participaciones`, no del préstamo, porque la deuda es de una persona:

```text
cuota_individual: participacion_id, numero_cuota, fecha_vencimiento,
                  monto_capital, monto_interes, monto_total, estado
UNIQUE (participacion_id, numero_cuota)
```

`cuotas_grupales` **deja de ser tabla** y pasa a ser la vista `v_cuotas_grupales` (agrupa por `numero_cuota` y suma). Así desaparece por construcción el bug de los "descuadres fantasma": no hay dos lugares donde vive el mismo saldo.

**Alternativa descartada:** mantener `cuotas_grupales` como tabla espejo sincronizada por observers. Es exactamente el patrón que produjo los descuadres de `main`.

### 2.3 `participaciones` sostiene la regla "un activo por producto"

Es `prestamo_individual` renombrada y adelgazada:

```text
participaciones: prestamo_id, cliente_id, monto_participacion, estado
UNIQUE (prestamo_id, cliente_id)
```

Sus columnas de dinero (`monto_devolver_individual`, `monto_cuota_prestamo_individual`, `seguro`, `interes`) se eliminan: ya viven en `cuota_individual`.

Sin esta tabla no se puede responder *"¿este cliente ya tiene un préstamo activo de este producto?"* antes de desembolsar, porque las cuotas todavía no existen. Derivarlo de cuotas es caro y llega tarde.

### 2.4 `pagos` es el hecho, `detalles_pago` la distribución

```text
pagos:          id, prestamo_id, monto, metodo, codigo_operacion,
                fecha_pago, registrado_por, estado
detalles_pago:  id, pago_id, cuota_individual_id,
                monto_capital, monto_interes, monto_mora, estado
```

Un código de operación puede pagar varios clientes y varias cuotas: un `pago`, N `detalles_pago`. Por eso `pagos` **no** lleva `cliente_id` y **pierde** `cuota_grupal_id`. La pregunta *"quién pagó cuánto"* se responde en `detalles_pago`.

**Alternativa descartada:** una tabla `aplicacion_pago` nueva. `detalles_pago` ya es esa tabla; solo le faltaba la cuota atómica y el desglose capital/interés/mora.

### 2.5 `producto_financiero` es catálogo, la campaña es una vigencia

`prestamos.producto_financiero_id` es obligatorio. El préstamo **copia** tasa, frecuencia y plazo al crearse: si la tasa del producto cambia mañana, los contratos viejos no se mueven. Eso es versionado de contrato, no duplicación.

Una campaña es una fila de `producto_financiero` con `vigencia_desde` / `vigencia_hasta`. No hay tabla de campañas.

### 2.6 Un solo `movimiento_financiero`, sin triggers

```text
movimiento_financiero: id, tipo (ingreso|egreso), concepto, monto, fecha,
                       referencia_tipo, referencia_id, categoria_id,
                       creado_por, estado
```

`ingresos` y `egresos` se unifican. El asiento lo escribe el **servicio, dentro de la transacción**, con contexto: sabe si es un pago, una reversión o una condonación.

**Alternativa descartada:** triggers de base de datos. Lógica invisible, no testeable, disparada por cualquier `UPDATE`. Es el mecanismo que produjo la doble escritura en `Antigravity`.

### 2.7 Tablas que no entran al baseline

| Tabla | Motivo |
|---|---|
`cuotas_grupales` | derivable con `SUM` → vista |
`reagrupaciones` | derivable de `grupo_cliente` + `prestamos.origen` |
`subcategorias` | `categorias.parent_id` alcanza |
`ingresos` / `egresos` | unificadas en `movimiento_financiero` |
`audit_logs` | duplica `prestamo_historial`, `separaciones_clientes.ejecutado_por`, `ajuste_deuda.creado_por`, `movimiento_financiero.creado_por` |
`cliente_scoring` | feature futura, sin lector hoy |
`metas_mensuales` | feature futura, sin lector hoy |
`metricas_diarias` | es una vista, no una tabla |

Tres criterios para decidir la próxima vez:

1. Si se deriva con un `SUM`, es vista.
2. Si el evento tiene dinero o responsable propio, es tabla.
3. Si su ausencia solo obliga a un `JOIN` más, no se crea.

### 2.8 Las migraciones se editan, no se parchean

Mientras no existan datos reales ni producción, un archivo de migración describe el **esquema final**, no una secuencia de correcciones. `ALTER TABLE` se permite recién cuando haya datos que preservar. `migrate:fresh --seed` es el criterio de cierre.

## 3. DER

```mermaid
erDiagram
    personas ||--o| asesores : "es"
    personas ||--o| clientes : "es"
    asesores ||--o{ grupos : "atiende"
    grupos ||--o{ grupo_cliente : "tiene"
    clientes ||--o{ grupo_cliente : "integra"
    producto_financiero ||--o{ prestamos : "condiciones"
    grupos ||--o{ prestamos : "grupal"
    clientes ||--o{ prestamos : "individual"
    prestamos ||--o{ participaciones : "reparte"
    clientes ||--o{ participaciones : "participa"
    participaciones ||--o{ cuota_individual : "genera"
    prestamos ||--o{ pagos : "recibe"
    pagos ||--o{ detalles_pago : "distribuye"
    cuota_individual ||--o{ detalles_pago : "se aplica"
    cuota_individual ||--o{ moras : "devenga"
    prestamos ||--o{ ajuste_deuda : "ajusta"
    prestamos ||--o{ prestamo_historial : "registra"
    prestamos ||--o{ documentos : "adjunta"
    clientes ||--o{ documentos : "adjunta"
    clientes ||--o{ separaciones_clientes : "se separa"
    prestamos ||--o{ separaciones_clientes : "origen"
    prestamos ||--o{ movimiento_financiero : "genera"
    categorias ||--o{ movimiento_financiero : "clasifica"
    categorias ||--o{ categorias : "subcategoria"

    personas {
        bigint id PK
        string dni UK
        string nombre
        string apellidos
        string sexo
        string celular
        string estado
    }
    asesores {
        bigint id PK
        bigint persona_id FK
        bigint user_id FK
        string codigo_asesor
        date fecha_ingreso
        string estado
    }
    clientes {
        bigint id PK
        bigint persona_id FK
        string infocorp
        string ciclo
        string actividad
        string estado
    }
    grupos {
        bigint id PK
        bigint asesor_id FK
        string nombre
        date fecha_registro
        string calificacion
        string estado
    }
    grupo_cliente {
        bigint id PK
        bigint grupo_id FK
        bigint cliente_id FK
        string rol
        date fecha_ingreso
        date fecha_salida
        string estado
    }
    producto_financiero {
        bigint id PK
        string codigo UK
        string nombre
        string tipo
        decimal tasa_interes
        decimal tasa_mora
        string frecuencia_pago
        int plazo_min_cuotas
        int plazo_max_cuotas
        decimal monto_min
        decimal monto_max
        int integrantes_min
        int integrantes_max
        int max_prestamos_activos_por_cliente
        int dias_recuperacion
        date vigencia_desde
        date vigencia_hasta
        string estado
    }
    prestamos {
        bigint id PK
        bigint producto_financiero_id FK
        bigint grupo_id FK
        bigint cliente_id FK
        bigint asesor_id FK
        string tipo
        decimal monto_solicitado
        decimal monto_aprobado
        decimal monto_final
        decimal tasa_interes
        decimal tasa_mora
        string frecuencia_pago
        int numero_cuotas
        date fecha_solicitud
        date fecha_aprobacion
        date fecha_firma
        date fecha_desembolso
        string origen
        bigint prestamo_origen_id FK
        string estado
    }
    participaciones {
        bigint id PK
        bigint prestamo_id FK
        bigint cliente_id FK
        decimal monto_participacion
        string estado
    }
    cuota_individual {
        bigint id PK
        bigint participacion_id FK
        int numero_cuota
        date fecha_vencimiento
        decimal monto_capital
        decimal monto_interes
        decimal monto_total
        string estado
    }
    pagos {
        bigint id PK
        bigint prestamo_id FK
        decimal monto
        string metodo
        string codigo_operacion
        datetime fecha_pago
        bigint registrado_por FK
        string estado
    }
    detalles_pago {
        bigint id PK
        bigint pago_id FK
        bigint cuota_individual_id FK
        decimal monto_capital
        decimal monto_interes
        decimal monto_mora
        string estado
    }
    moras {
        bigint id PK
        bigint cuota_individual_id FK
        int dias_atraso
        decimal monto_mora
        date fecha_calculo
        string estado
    }
    ajuste_deuda {
        bigint id PK
        bigint prestamo_id FK
        string tipo
        decimal monto
        string motivo
        bigint creado_por FK
        string estado
    }
    separaciones_clientes {
        bigint id PK
        bigint cliente_id FK
        bigint prestamo_origen_id FK
        bigint grupo_origen_id FK
        decimal deuda_congelada
        decimal penalizacion
        date fecha_separacion
        string motivo
        bigint ejecutado_por FK
        string estado
    }
    movimiento_financiero {
        bigint id PK
        string tipo
        string concepto
        decimal monto
        datetime fecha
        string referencia_tipo
        bigint referencia_id
        bigint categoria_id FK
        bigint creado_por FK
        string estado
    }
    documentos {
        bigint id PK
        bigint prestamo_id FK
        bigint cliente_id FK
        string tipo
        string ruta
        string mime
        bigint subido_por FK
        string estado
    }
    categorias {
        bigint id PK
        bigint parent_id FK
        string nombre
        string tipo
        string estado
    }
    prestamo_historial {
        bigint id PK
        bigint prestamo_id FK
        string desde
        string hacia
        bigint actor_id FK
        string motivo
        datetime created_at
    }
```

> `prestamos.grupo_id` y `prestamos.cliente_id` son excluyentes: uno obligatorio, el otro `NULL` (`chk_prestamo_dueno`). El diagrama no puede dibujar la exclusión; la garantiza el motor.

## 4. Ciclo de vida del préstamo

### 4.1 Principio

**El estado indica de quién es la pelota.** Un estado sin dueño identificable no es un estado, es un evento.

| Estado | La pelota la tiene | Qué espera | Sale con |
|---|---|---|---|
`pendiente` | Jefe de créditos | primera revisión | aprobar / observar / rechazar / cancelar |
`observado` | Asesor | corregir y reenviar | reenviar / rechazar |
`aprobado` | Asesor | la reunión con el cliente o grupo | firmar / cancelar / cambio material |
`firmado` | Jefe de operaciones | desembolso | desembolsar / cancelar |
`activo` | Asesor | cobranza | última cuota pagada |
`finalizado` | — | cerrado | — |
`rechazado` | — | cerrado | — |
`cancelado` | — | cerrado | — |

Roles del sistema: `super_admin`, `Asesor`, `Jefe de operaciones`, `Jefe de creditos`. **No existe rol Cajero**: la cobranza la hace el asesor de la cartera; JO y JC también pueden registrar pagos; el desembolso lo registra JO.

### 4.2 Transiciones

| # | Desde | Disparador | Hacia | Quién | Guarda |
|---|---|---|---|---|---|
1 | — | crear | `pendiente` | Asesor | producto vigente; integrantes entre `min` y `max`; monto en rango |
2 | `pendiente` | observar | `observado` | JC | observación no vacía |
3 | `pendiente` | aprobar | `aprobado` | JC | `monto_aprobado ≤ monto_solicitado`; cliente sin otro activo del mismo producto |
4 | `pendiente` | rechazar | `rechazado` | JC | motivo |
5 | `pendiente` | desiste | `cancelado` | Asesor o JC | motivo tipado |
6 | `observado` | reenviar | `pendiente` | Asesor | — |
7 | `observado` | rechazar | `rechazado` | JC | motivo |
8 | `aprobado` | baja `monto_final` | `aprobado` | Asesor | `monto_final ≤ monto_aprobado` |
9 | `aprobado` | cambio material | `pendiente` | **sistema** | integrantes, plazo, frecuencia, producto, o suba de cualquier monto |
10 | `aprobado` | firmar | `firmado` | Asesor | evidencia completa; `monto_final` definido |
11 | `aprobado` | desiste | `cancelado` | Asesor o JC | motivo tipado |
12 | `firmado` | desembolsar | `activo` | JO | genera cuotas atómicas y asiento de egreso |
13 | `firmado` | no se concreta | `cancelado` | JC o Asesor | motivo tipado |
14 | `activo` | última cuota | `finalizado` | **sistema** | todas las cuotas en `pagada` o `cancelada` |

No existe `activo → cancelado`: una vez que salió el dinero, se revierte con `ajuste_deuda`, no se cancela.

No existe el estado `corregido`: cuando el asesor corrige y reenvía, la pelota vuelve al JC, y eso **es** `pendiente`. La historia de cuántas vueltas dio vive en `prestamo_historial`.

Motivos tipados de cancelación: `desistio_cliente`, `grupo_disuelto`, `no_cumple_requisitos`, `error_operativo`.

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

### 4.3 La reunión ocurre en `aprobado`

Este es el detalle que ordena todo el caso de uso: **`firmar` cierra la reunión, no la comienza.**

```text
JC aprueba 5.000            -> aprobado
Reunión con el cliente:
  falta un integrante      -> quitar integrante   -> pendiente (revisa el JC)
  quieren 4.000            -> bajar monto_final   -> sigue aprobado
  quieren 6.000            -> subir monto         -> pendiente
  todos de acuerdo         -> fotos + firmas      -> firmado
JO desembolsa 4.000         -> activo
```

Así no existe el caso "faltó un integrante en `firmado`": si falta alguien, todavía se está en `aprobado`.

### 4.4 Los tres montos

```text
monto_solicitado    asesor, al crear
monto_aprobado      JC, ≤ solicitado
monto_final         asesor en la reunión, ≤ aprobado
```

**Regla monotónica: `monto_final ≤ monto_aprobado ≤ monto_solicitado`.**

Bajar es libre. Subir obliga a volver a `pendiente`, porque es una decisión crediticia nueva. Si el JC ve que el monto pedido es excesivo, **no necesita observar**: aprueba con un `monto_aprobado` menor.

`observado` queda reservado para lo que no es un número: falta documentación, el grupo no llega al mínimo de integrantes, capacidad de pago dudosa.

### 4.5 Matriz de edición

| Campo | pendiente | observado | aprobado | firmado | activo |
|---|---|---|---|---|---|
| Integrantes | Asesor | Asesor | → `pendiente` | ✕ | ✕ |
| `monto_solicitado` | Asesor | Asesor | ✕ | ✕ | ✕ |
| `monto_aprobado` | — | JC | JC, solo ↓ | ✕ | ✕ |
| `monto_final` | — | — | Asesor, solo ↓ | congelado | ✕ |
| Plazo / frecuencia / producto | Asesor | Asesor | → `pendiente` | ✕ | ✕ |
| Evidencia (fotos, cartilla) | — | — | — | Asesor | ✕ |
| Pagos | ✕ | ✕ | ✕ | ✕ | Asesor, JO, JC |

La transición a `pendiente` no la decide una persona: la dispara el sistema al detectar un cambio material.

## 5. Parámetros del producto

Todo lo configurable por `super_admin` vive en `producto_financiero`:

| Parámetro | Ejemplo | Por qué |
|---|---|---|
`frecuencia_pago` | `semanal` | define la fecha de cada cuota |
`plazo_min_cuotas` / `plazo_max_cuotas` | 8 / 16 | el plazo se expresa en **cuotas**, no en meses |
`monto_min` / `monto_max` | 500 / 5000 | rango de la solicitud |
`integrantes_min` / `integrantes_max` | 4 / 6 | solo aplica a `tipo = grupal`; `NULL` en individual |
`max_prestamos_activos_por_cliente` | 1 | **por producto**: habilita `grupal-emprendedor` + `independiente` + `extension-independiente` a la vez, pero nunca dos del mismo |
`dias_recuperacion` | 60 | umbral para declarar recuperación (no es estado) |
`tasa_interes` / `tasa_mora` / `tipo_calculo_mora` | 3,5 % / 1 % | se copian al préstamo al crearse |
`permite_retanqueo` | `true` | habilita un préstamo nuevo sobre uno finalizado |
`vigencia_desde` / `vigencia_hasta` | 2026-03-01 / 2026-06-30 | campaña = producto con ventana de vigencia |
`estado` | `vigente` | reemplaza al booleano `activo` |

La validación de `max_prestamos_activos_por_cliente` corre **al aprobar**, no al crear: un grupo puede cambiar de integrantes después.

## 6. Invariantes

Se implementan en el servicio y se testean una por una. Una transición inválida lanza excepción, no se ignora.

1. `monto_final ≤ monto_aprobado ≤ monto_solicitado`.
2. `participaciones` de un préstamo grupal respeta `integrantes_min` y `integrantes_max` del producto.
3. Un cliente no supera `max_prestamos_activos_por_cliente` préstamos activos de un mismo producto.
4. No se firma sin evidencia; no se desembolsa sin `firmado`.
5. Solo `activo` genera cuotas, y las genera una sola vez (idempotente).
6. `SUM(detalles_pago) ≤ pagos.monto`, y `SUM(detalles_pago)` por cuota no supera `cuota_individual.monto_total`.
7. `prestamos` tiene exactamente un dueño (`chk_prestamo_dueno`).
8. Ningún préstamo en `activo` se cancela.
9. Un `movimiento_financiero` por hecho: desembolso, pago y ajuste generan exactamente un asiento cada uno, dentro de la misma transacción.

## 7. Baseline de migraciones

18 tablas de dominio, en orden de dependencia. Las tablas de framework (`users`, `sessions`, `cache`, `jobs`, `permissions`) no se modifican.

```text
 1. personas
 2. asesores
 3. clientes
 4. grupos
 5. grupo_cliente
 6. producto_financiero
 7. prestamos
 8. participaciones
 9. cuota_individual
10. pagos
11. detalles_pago
12. moras
13. ajuste_deuda
14. separaciones_clientes
15. documentos
16. categorias
17. movimiento_financiero
18. prestamo_historial
+ VIEW v_cuotas_grupales
```

Un archivo por tabla, sin `ALTER` posteriores. Criterio de cierre: `php artisan migrate:fresh --seed` limpio y `php artisan test` verde.

## 8. Convenciones

- **Base de datos:** `snake_case` en minúsculas (`pendiente`, `en_mora`). Los valores de estado son datos, no identificadores.
- **PHP:** enum `PascalCase` (`EstadoPrestamo::Pendiente`) casteado en el modelo (`$casts = ['estado' => EstadoPrestamo::class]`). Un estado inválido falla al escribir, no tres pantallas después.
- **Toda entidad tiene `estado`** y **nunca se borra físicamente**.
- **Excepción documentada:** `prestamo_historial` es append-only y no lleva `estado`; sus filas no se editan ni se borran, ni física ni lógicamente.

## 9. Consecuencias

**Positivas**
- Un pago puede cubrir varios clientes y varios préstamos con un solo código de operación.
- Transferir una cuota entre préstamos es un `UPDATE`, no una migración.
- El desembolso tiene puerta: nada se activa sin `firmado`.
- No hay tablas espejo, así que no hay descuadres por doble escritura.
- El esquema final se lee en 18 archivos.

**Costos asumidos**
- `participaciones` se escribe antes de generar cuotas: hay un paso más en el servicio de desembolso.
- La vista `v_cuotas_grupales` no es indexable; si el reporting grupal se vuelve caliente, se resuelve con índices en `cuota_individual`, no volviendo a la tabla.
- `ajuste_deuda` y `separaciones_clientes` conviven: son preguntas distintas (*cuánto condonamos* vs *quién movió a quién*).

## 10. Fuera de alcance

- `audit_logs` con hash-chain (feature de tesis, con sus tests).
- `cliente_scoring` y `metas_mensuales` (features nuevas, sin lector hoy).
- `metricas_diarias` (vista de dashboard, se resuelve en el resource).
- Retanqueo automático y reagrupación masiva.

Estas features, cuando se implementen, agregan tablas propias sobre este baseline.
