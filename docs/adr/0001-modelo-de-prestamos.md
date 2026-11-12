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
| El pago apunta a una cuota grupal | `pagos.cuota_grupal_id` limita el comprobante a una cuota; el detalle ya permitía repartir entre clientes |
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
CONSTRAINT chk_prestamos_dueno CHECK (
  (tipo = 'grupal'     AND grupo_id IS NOT NULL AND cliente_id IS NULL) OR
  (tipo = 'individual' AND grupo_id IS NULL     AND cliente_id IS NOT NULL)
)
```

**Alternativa descartada:** dos tablas `prestamo_grupal` / `prestamo_individual`. Obligaría a mantener dos estructuras para el mismo contrato. Con una tabla, una transferencia puede conservar la identidad de la cuota y cambiar su `participacion_id` hacia una participación del préstamo destino. La operación completa requiere transacción y trazabilidad; no es un `UPDATE` aislado de `prestamo_id`.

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

Se eliminan los totales duplicados (`monto_devolver_individual`, `monto_cuota_prestamo_individual`, `interes`); capital e interés se expresan por cuota. El baseline no define un seguro: eliminar su columna anterior **no significa** que esté incluido en el interés. Antes de habilitar el cálculo contractual se debe resolver explícitamente si ese cobro sigue existiendo y cómo se distribuye.

Sin esta tabla no se puede responder *"¿este cliente ya tiene un préstamo activo de este producto?"* antes de desembolsar, porque las cuotas todavía no existen. Derivarlo de cuotas es caro y llega tarde.

### 2.4 `pagos` es el hecho, `detalles_pago` la distribución

```text
pagos:          id, prestamo_id, monto, metodo, codigo_operacion,
                fecha_pago, registrado_por_id, estado
detalles_pago:  id, pago_id, cuota_individual_id,
                monto_capital, monto_interes, monto_mora, estado
```

Un código de operación puede pagar varios clientes y varias cuotas **del mismo préstamo**: un `pago`, N `detalles_pago`. Por eso `pagos` **no** lleva `cliente_id` y **pierde** `cuota_grupal_id`. La pregunta *"a qué cliente y cuota se imputó cuánto"* se responde en `detalles_pago`; no identifica necesariamente a la persona que entregó físicamente el dinero. La pertenencia de cada cuota al préstamo del pago se validará en el servicio, dentro de la transacción.

**Alternativa descartada:** una tabla `aplicacion_pago` nueva. `detalles_pago` ya es esa tabla; solo le faltaba la cuota atómica y el desglose capital/interés/mora.

### 2.5 `producto_financiero` es catálogo, la campaña es una vigencia

`prestamos.producto_financiero_id` es obligatorio. El préstamo **copia** tasa, frecuencia y plazo al crearse: si la tasa del producto cambia mañana, los contratos viejos no se mueven. Eso es versionado de contrato, no duplicación.

Una campaña es una fila de `producto_financiero` con `vigencia_desde` / `vigencia_hasta`. No hay tabla de campañas.

### 2.6 Un solo `movimiento_financiero`, sin triggers

```text
movimiento_financiero: id, tipo (ingreso|egreso), concepto, monto, fecha,
                       referencia_tipo, referencia_id, categoria_id,
                       creado_por_id, estado
```

`ingresos` y `egresos` se unifican. El asiento lo escribe el **servicio, dentro de la transacción**, con contexto: sabe si es un pago, una reversión o una condonación.

**Alternativa descartada:** triggers de base de datos. Son testeables, pero repartirían la escritura financiera entre el motor, los observers y los servicios. Se elige un único punto de escritura transaccional y verificable; el baseline no incorpora triggers ni conserva tablas espejo.

### 2.7 Tablas que no entran al baseline

| Tabla | Motivo |
|---|---|
`cuotas_grupales` | derivable con `SUM` → vista |
`reagrupaciones` | derivable de `grupo_cliente` + `prestamos.origen` |
`subcategorias` | `categorias.parent_id` alcanza |
`ingresos` / `egresos` | unificadas en `movimiento_financiero` |
`audit_logs` | auditoría transversal diferida; las referencias de autor existentes no equivalen a registrar todos los cambios |
`cliente_scoring` | feature futura, sin lector hoy |
`metas_mensuales` | feature futura, sin lector hoy |
`metricas_diarias` | es una vista, no una tabla |

Tres criterios para decidir la próxima vez:

1. Si se deriva con un `SUM`, es vista.
2. Si el evento tiene dinero o responsable propio, es tabla.
3. Si su ausencia solo obliga a un `JOIN` más, no se crea.

### 2.8 Las migraciones se editan, no se parchean

Mientras no existan datos reales ni producción, un archivo de migración describe el **esquema final**, no una secuencia de correcciones. No se agregan archivos de parche para corregir ese baseline. Las migraciones incrementales se habilitan cuando haya datos que preservar; el SQL necesario para declarar restricciones dentro de la migración creadora no es un parche posterior. `migrate:fresh --seed` es el criterio de cierre del esquema.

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
        bigint registrado_por_id FK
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
        bigint creado_por_id FK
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
        bigint ejecutado_por_id FK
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
        bigint creado_por_id FK
        string estado
    }
    documentos {
        bigint id PK
        bigint prestamo_id FK
        bigint cliente_id FK
        string tipo
        string ruta
        string mime
        bigint subido_por_id FK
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

> `prestamos.grupo_id` y `prestamos.cliente_id` son excluyentes: uno obligatorio, el otro `NULL` (`chk_prestamos_dueno`). El diagrama no puede dibujar la exclusión; la garantiza el motor.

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
8b | `aprobado` | baja `monto_aprobado` | `aprobado` | JC | no queda por debajo de un `monto_final` ya definido; si lo supera el final acordado, se requiere nueva revisión, no un ajuste silencioso |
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
| `monto_solicitado` | Asesor | Asesor | cambio material → `pendiente` | ✕ | ✕ |
| `monto_aprobado` | JC al aprobar | — | JC, solo ↓ sin quedar debajo del final acordado | ✕ | ✕ |
| `monto_final` | — | — | Asesor, solo ↓ | congelado | ✕ |
| Plazo / frecuencia / producto | Asesor | Asesor | → `pendiente` | ✕ | ✕ |
| Evidencia (fotos, cartilla) | — | — | Asesor, antes de firmar | solo lectura | solo lectura |
| Pagos | ✕ | ✕ | ✕ | ✕ | Asesor, JO, JC |

La transición a `pendiente` no la decide una persona: la dispara el sistema al detectar un cambio material.

Al invalidar una aprobación, el servicio debe conservar su historia y limpiar los importes aprobados/finales que ya no correspondan; no puede mantener un `monto_final` superior al aprobado mientras vuelve a revisión. La firma valida los archivos previamente cargados en `aprobado`; no se exige cargar evidencia por primera vez después de llegar a `firmado`.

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
`tasa_interes` / `tasa_mora` | 3,5 % / 1 % | se copian al préstamo al crearse; el algoritmo y su periodicidad deben definirse antes de habilitar el cálculo |
`vigencia_desde` / `vigencia_hasta` | 2026-03-01 / 2026-06-30 | campaña = producto con ventana de vigencia |
`estado` | `vigente` | reemplaza al booleano `activo` |

La validación de `max_prestamos_activos_por_cliente` debe ejecutarse al aprobar y repetirse al desembolsar dentro de una transacción con bloqueo por cliente. Validarla solamente al aprobar deja una carrera entre solicitudes todavía no activas. El baseline incorpora las relaciones e índices necesarios, no implementa todavía esa regla de servicio.

`tipo_calculo_mora` y `permite_retanqueo`, mencionados en una propuesta anterior, **no forman parte del DER implementado**. Se difieren hasta acordar sus valores y efectos; no se agrega un parámetro sin comportamiento definido.

## 6. Invariantes

Se implementan en el servicio y se testean una por una. Una transición inválida lanza excepción, no se ignora.

1. `monto_final ≤ monto_aprobado ≤ monto_solicitado`.
2. `participaciones` de un préstamo grupal respeta `integrantes_min` y `integrantes_max` del producto.
3. Un cliente no supera `max_prestamos_activos_por_cliente` préstamos activos de un mismo producto.
4. No se firma sin evidencia; no se desembolsa sin `firmado`.
5. Solo `activo` genera cuotas, y las genera una sola vez (idempotente).
6. En un pago contabilizado, la suma de capital, interés y mora de sus detalles debe igualar `pagos.monto`. Por cuota, capital e interés no superan sus importes originales netos de ajustes; la mora se valida por separado, porque no forma parte de `cuota_individual.monto_total`. Los detalles deben corresponder al préstamo del pago. Estas sumas entre filas se validarán en el servicio transaccional, no mediante un `CHECK` de fila.
7. `prestamos` tiene exactamente un dueño (`chk_prestamos_dueno`).
8. Ningún préstamo en `activo` se cancela.
9. Cada hecho de caja (desembolso, cobro o reversión) genera su movimiento una sola vez, dentro de la misma transacción. Una condonación sin efectivo modifica deuda, pero no crea por sí sola un ingreso o egreso de caja. El detalle de reversión e idempotencia queda pendiente en el servicio financiero.

## 7. Baseline de migraciones

18 tablas de dominio, en orden de dependencia. Se conserva la infraestructura (`users`, `sessions`, `cache`, `jobs`, permisos); únicamente se consolida `users.active` en su migración original para retirar sus dos parches anteriores.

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

Un archivo por tabla, sin migraciones posteriores de parche. Para esta entrega de esquema, el cierre exige `migrate:fresh --seed`, rollback y reaplicación limpios en `financiera_pruebas`, pruebas del esquema aprobadas y resultado completo de la suite registrado. La suite de aplicación completamente verde sigue siendo requisito de cierre de la **integración** (§11), no una afirmación de que los consumidores anteriores ya funcionan.

## 8. Convenciones

- **Base de datos:** `snake_case` en minúsculas (`pendiente`, `en_mora`). Los valores de estado son datos, no identificadores.
- **PHP:** enum `PascalCase` (`EstadoPrestamo::Pendiente`) casteado en el modelo (`$casts = ['estado' => EstadoPrestamo::class]`). Un estado inválido falla al escribir, no tres pantallas después.
- **Toda entidad tiene `estado`** y **nunca se borra físicamente**.
- **Excepción documentada:** `prestamo_historial` es append-only y no lleva `estado`; sus filas no se editan ni se borran, ni física ni lógicamente.

## 9. Consecuencias

**Positivas**
- Un pago puede cubrir varios clientes y cuotas de un mismo préstamo con un solo código de operación.
- Transferir una cuota conserva su identidad mediante `participacion_id`; no requiere moverla entre dos tablas de tipos de préstamo.
- El desembolso tiene puerta: nada se activa sin `firmado`.
- No hay tablas espejo, así que no hay descuadres por doble escritura.
- El esquema final se lee en 18 archivos.

**Costos asumidos**
- `participaciones` se escribe al preparar la solicitud, antes de firmar y de generar cuotas, para identificar integrantes y montos en la cartilla.
- La vista `v_cuotas_grupales` no es indexable; si el reporting grupal se vuelve caliente, se resuelve con índices en `cuota_individual`, no volviendo a la tabla.
- `ajuste_deuda` y `separaciones_clientes` conviven: son preguntas distintas (*cuánto condonamos* vs *quién movió a quién*).

## 10. Fuera de alcance

- `audit_logs` con hash-chain (feature de tesis, con sus tests).
- `cliente_scoring` y `metas_mensuales` (features nuevas, sin lector hoy).
- `metricas_diarias` (vista de dashboard, se resuelve en el resource).
- Retanqueo automático y reagrupación masiva.

Estas features, cuando se implementen, agregan tablas propias sobre este baseline.

## 11. Impacto en la aplicación y plan de integración

**El baseline es una entrega de esquema, no una aplicación financiera ya migrada.** Se implementa en `feat/schema-baseline`; `main` permanece sin cambios. La adaptación Eloquent, las pantallas y los servicios se dejan pendientes como unidades funcionales con sus propias pruebas, en lugar de agregar alias para simular compatibilidad con tablas eliminadas.

### 11.1 Contrato de integración

| Antes | Después | Consecuencia |
|---|---|---|
| `prestamo_individual` / `PrestamoIndividual` | `participaciones` / `Participacion` | Migrar relaciones, formularios anidados, cartilla y factories; no basta cambiar `$table` porque desaparecen importes derivados. |
| `cuotas_grupales` editable | `cuota_individual` + `v_cuotas_grupales` de lectura | Las escrituras apuntarán a cuotas atómicas. La vista no tendrá observer, factory de escritura ni acciones editar/borrar. |
| `cuotaGrupal.prestamo.grupo` desde `Pago` | `prestamo.grupo` | Migrar autorización de cartera, filtros y PDFs, contemplando préstamos individuales sin grupo. |
| `detalles_pago.prestamo_individual_id` | `detalles_pago.cuota_individual_id` | Cada imputación identifica una cuota y su cliente mediante la participación. |
| `moras.cuota_grupal_id` | `moras.cuota_individual_id` | Calcular y cobrar mora por deudor; agrupar solamente para lectura. |
| `estado_cliente`, `estado_asesor`, `estado_grupo`, `estado_grupo_cliente`, `estado_pago` | `estado` en cada entidad de dominio | Actualizar `$fillable`, casts, scopes, filtros, validación y políticas. `users.active` sigue siendo infraestructura existente, no se renombra en esta entrega. |
| `DNI`, `nombre_grupo`, `nombre_categoria` | `dni`, `nombre`, `nombre` | Actualizar formularios, búsquedas, exports y factories; no mantener columnas duplicadas. |
| `monto_prestado_total`, `cantidad_cuotas`, `frecuencia` | tres montos, `numero_cuotas`, `frecuencia_pago` | Los contratos y cronogramas deben usar el monto de la etapa correcta, no un accessor de compatibilidad. |
| `ingresos`, `egresos`, `subcategorias` | `movimiento_financiero`, `categorias.parent_id` | Reemplazar recursos y relaciones; conservar la referencia al hecho que originó cada movimiento. |

El baseline no agrega `deleted_at`: la baja lógica se expresa con `estado`. Las claves foráneas restrictivas evitan cascadas, pero **no prohíben por sí solas borrar una fila sin dependientes**. Esa prohibición y la inmutabilidad del historial necesitan controles de aplicación y permisos de base de datos; siguen pendientes, no se consideran resueltas por las migraciones.

Precisiones del esquema implementado:

- Hay 18 migraciones de tablas de dominio y una migración de vista, además de las cuatro existentes de infraestructura. `users.active` se consolida en su archivo original; se conservan sin cambios cache, jobs y permisos de Spatie.
- Los `CHECK` se declaran con SQL estático en la misma migración creadora: Laravel no ofrece `Blueprint::check()`. Esto no introduce archivos `ALTER` de parche ni una secuencia de correcciones del esquema.
- La FK compuesta `(producto_financiero_id, tipo)` exige que el préstamo corresponda al tipo de producto. El dueño exclusivo y los ocho estados de préstamo también se validan en MySQL, con comparación sensible a mayúsculas.
- `cuota_individual.monto_total` es una columna generada por el motor (`capital + interés`), no un total editable. Sus estados permitidos son `pendiente`, `pagada`, `vencida`, `cancelada`; en cuotas, `cancelada` significa condonación completa del remanente, no traslado ni eliminación.
- `pagos.estado` admite `registrado` y `anulado`; `detalles_pago.estado`, `activo` y `anulado`. Un pago anulado o un detalle anulado no reduce saldo. El servicio de reversión y sus permisos siguen pendientes.
- `v_cuotas_grupales` produce una fila por préstamo grupal y número de cuota. Si divergen fechas individuales, muestra la más temprana; conserva las fechas originales en las cuotas. Separa capital/interés pagados de capital/interés condonados por cancelación completa, y no convierte condonación en efectivo cobrado. La mora no se incluye en ese saldo. Una cuota grupal cerrada con alguna condonación se muestra `cancelada`, no `pagada`; un pago completo se reconoce aunque el estado individual aún no se haya actualizado.
- `moras` tiene una fila de devengo actual por cuota, no una bitácora diaria. `movimiento_financiero.monto` es una magnitud positiva: `tipo` define ingreso o egreso. Las referencias `referencia_tipo`/`referencia_id` no son FKs polimórficas verificadas por MySQL; su integridad corresponde al servicio.
- Las columnas opcionales de identificación, domicilio y datos del cliente se conservan; el DER muestra el núcleo, no todos esos atributos. No se inventa un producto vigente ni tasas contractuales de negocio en los seeders.

### 11.2 Modelos, observers y servicios — pendientes

| Unidad | Archivos afectados | Trabajo y criterio de cierre |
|---|---|---|
| Personas y cartera | `app/Models/{Persona,Asesor,Cliente,Grupo,GrupoCliente}.php`; recursos y factories correspondientes | Alinear nombres y estados; usar `grupo_cliente` con fechas y estado sin `detach()` destructivo; probar visibilidad por asesor y rechazo de borrado físico. |
| Solicitud y revisión | `app/Models/Prestamo.php`, `app/Models/PrestamoIndividual.php`, `app/Filament/Dashboard/Resources/PrestamoResource.php` y sus páginas | Crear `ProductoFinanciero`, `Participacion` y enums; implementar las transiciones de §4 con autorización y registro de historial. Resolver montos por integrante en cada etapa antes de habilitar firma. |
| Desembolso | `app/Observers/PrestamoObserver.php`, `app/Observers/PrestamoIndividualObserver.php`, `app/Providers/AppServiceProvider.php` | Sustituir cálculos/eventos antiguos por un servicio transaccional: bloquear clientes, revalidar límite por producto, generar cuotas una sola vez, registrar salida de caja y activar. Aprobar no genera cuotas. |
| Cobranza y mora | `app/Models/{Pago,CuotasGrupales,Mora}.php`, `app/Observers/{PagoObserver,CuotasGrupalesObserver}.php`, recursos de pagos y página `Moras` | Crear `CuotaIndividual` y `DetallePago` (hoy no existe el modelo importado por el asistente); registrar pago, distribución y movimiento en una transacción; impedir sobreaplicaciones y pagos cruzados entre préstamos. No ejecutar escrituras desde consultas GET ni desde la vista. |
| Ajustes y separaciones | modelos/servicios nuevos para `ajuste_deuda` y `separaciones_clientes` | Definir asignación por cuota y componente, reversión y vínculo origen/destino; conservar pagos ya realizados. No implementar la transferencia como modificación aislada de una FK. |
| Caja y categorías | `app/Models/{Ingreso,Egreso,Categoria,Subcategoria}.php` y recursos asociados | Reemplazar por movimientos y categorías jerárquicas; distinguir ajustes sin efectivo de movimientos de caja. |
| Evidencia e historial | modelos nuevos para `documentos` y `prestamo_historial` | Guardar archivos privados con autorización; firma exige evidencia; impedir actualización y eliminación del historial. |

Actualmente no existe `app/Services`. Se crearán únicamente servicios concretos para los casos de uso anteriores, sin introducir repositorios, DTOs genéricos ni otra capa de arquitectura. Los observers anteriores **no se retargetean** a las nuevas tablas: deben retirarse junto con sus escritores y pruebas cuando se implemente cada flujo.

También requieren retiro o adaptación los comandos `app/Console/Commands/SincronizarMontosPrestamos.php` y `VerificarCuotasGrupales.php`: hoy sobrescriben montos y saldos de cuotas grupales. No deben ejecutarse contra el baseline.

**Límite explícito de ajustes y separaciones:** las tablas aprobadas registran el importe y el hecho de origen, pero todavía no especifican el reparto de un ajuste por cuota/componente ni el vínculo de separación al préstamo destino. Sus operaciones financieras no quedan habilitadas por crear esas tablas. Antes de implementarlas se debe completar el DER y editar sus migraciones base en esta etapa sin datos reales; no se inventará ese reparto en un servicio ni se usará un texto libre en `tipo` para deducir el signo de un ajuste. La vista reconoce únicamente la cancelación completa indicada arriba, no ajustes parciales genéricos.

### 11.3 Rutas, controladores y documentos — pendientes

No se crean endpoints nuevos como efecto automático de una migración. Las URL actuales se inventarían con `php artisan route:list`; que una ruta aparezca no prueba que su consulta funcione con el baseline.

| Ruta actual | Consumidor | Cambio requerido |
|---|---|---|
| `GET /contratos/grupo/{grupoId}` | `ContratoGrupoController::imprimirContratos`, `resources/views/contratos/contrato.blade.php` | Migrar a una ruta por préstamo, por ejemplo `GET /contratos/prestamos/{prestamo}`, y actualizar el enlace de `PrestamoResource/Pages/ListPrestamo.php`. La URL actual no identifica el contrato. Seleccionar sus participaciones, no los integrantes actuales del grupo ni el último préstamo. Preparar cartilla antes de persistir cuotas; proteger con autenticación y política. |
| `GET /pagos/exportar/pdf` | `PagoPdfController::exportar`, `resources/views/pdf/pagos.blade.php` | Sustituir `cuotaGrupal.prestamo.grupo` por `prestamo` y detalle atómico; sin asesor asociado, denegar en vez de devolver toda la cartera. |
| `GET /moras/exportar-pdf` | `MoraPdfController::exportar`, `resources/views/pdf/moras.blade.php` | Consultar cuotas individuales con mora y agregar para el reporte; adaptar `estado` y autorización. |
| `GET /generar-esquema` | `AsistenteController::guardarEsquemaEnArchivo` | Tratar vistas por separado de tablas y restringir acceso: el esquema no debe exponerse públicamente. |
| Rutas Filament `/dashboard/*` | recursos, páginas y widgets | Mantener navegación solamente para flujos adaptados; actualizar consultas y autorización, no solo etiquetas. |

**Bloqueo de seguridad preexistente:** `routes/web.php` registra `GET /force-auth/{email}` sin autenticación y ejecuta `Auth::login()` con el usuario encontrado. También expone `/fix-routes` y la impresión de contratos sin middleware de acceso. Deben retirarse o protegerse antes de exponer la aplicación; no se modifican silenciosamente como parte del esquema.

`consultas_asistente` queda fuera de las 18 tablas aprobadas. Sus consumidores (`ConsultaAsistente` y la página `AsistenteVirtual`) deben retirarse o deshabilitarse antes de usar el baseline desde el panel. No se deja una tabla huérfana ni se presenta el asistente como adaptado.

La página `AsistenteVirtual` además ejecuta SQL generado y mantiene ejemplos con tablas y columnas eliminadas. Un scope Eloquent no restringe ese SQL automáticamente: revisar autorización y consultas es requisito antes de rehabilitarla. El dashboard personalizado `resources/views/vendor/filament-panels/pages/dashboard.blade.php` también contiene consultas directas que necesitan adaptación.

### 11.4 Verificación y límites de esta entrega

- [x] Crear las 18 tablas de dominio y la vista; retirar migraciones de dominio anteriores y parches.
- [x] Verificar en MySQL las restricciones de dueño, montos, unicidad y referencias.
- [x] Ejecutar `migrate:fresh --seed`, rollback y reaplicación **solo sobre `financiera_pruebas`**.
- [x] Ejecutar la suite completa y registrar los fallos, sin omitir ni saltar tests anteriores.
- [ ] Adaptar Eloquent, servicios, rutas, controladores, políticas, recursos y factories en las unidades anteriores.
- [ ] Ejecutar pruebas de extremo a extremo de solicitud → revisión → firma → desembolso → cobranza antes de considerar integrado el baseline.

No se ejecuta `migrate:fresh` sobre la base local de la aplicación durante esta entrega. La diferencia entre esquema nuevo y aplicación anterior queda deliberadamente visible en esta rama; no es un baseline listo para desplegar.

Referencia previa al cambio: `php artisan test` ejecutó **45 pruebas: 40 aprobadas y 5 fallidas**. Los fallos existentes corresponden a cuatro casos de `Tests\Unit\PanelAsesorTest` (nombre del grupo, monto de cuota, saldo pendiente y estado de mora) y `Tests\Feature\ExampleTest` (espera HTTP 200 en `/`, que redirige con 302). Los nuevos fallos por columnas o tablas retiradas deben registrarse aparte como integración pendiente, no atribuirse a esta referencia ni ocultarse con `skip`.

Resultado de esta entrega (MySQL, 2026-11-11):

| Verificación | Resultado |
|---|---|
| `php artisan test tests/Feature/Database/BaselineSchemaTest.php` | 22 aprobadas, 180 aserciones; incluye restricciones reales, agregación sin multiplicación de filas, pagos anulados, condonación completa, fechas divergentes y coherencia producto/préstamo |
| `vendor/bin/pint --test database/migrations tests/Feature/Database/BaselineSchemaTest.php` | 24 archivos aprobados |
| `DB_DATABASE=financiera_pruebas APP_ENV=testing php artisan migrate:fresh --seed --force` | correcto, incluso con una vista existente de una ejecución anterior |
| rollback y `migrate --seed --force` sobre esa misma base | correctos; 23 migraciones aplicadas, incluidas infraestructura y vista |
| `php artisan test` completo | **44 fallidas, 23 aprobadas, 182 aserciones**; integración anterior sin adaptar |
| `php artisan route:list --except-vendor --json` | 39 rutas; registro sin cambios, no prueba de compatibilidad de sus endpoints |
| Base local `emprendeconmigo` | sin aplicar el baseline: conserva `cuotas_grupales` y no tiene `participaciones` |

Los 43 casos de dominio anteriores fallan con el nuevo esquema: `tests/Unit/AsesorTest.php` (6), `ClienteTest.php` (5), `ConsultaAsistenteTest.php` (3), `GrupoTest.php` (4), `MoraTest.php` (4), `PagoTest.php` (9), `PanelAsesorTest.php` (5), `PrestamoTest.php` (3), y `tests/Feature/GestionIntegrantesTest.php` (4). Sus factories, modelos y consultas aún usan tablas o columnas retiradas. El fallo 44 es `tests/Feature/ExampleTest.php`, cuya expectativa de HTTP 200 ya fallaba antes. No se modificaron ni desactivaron estas pruebas; deben adaptarse junto con cada comportamiento de §11.2, no solamente renombrar sus expectativas.

Las pruebas del baseline comprueban el nombre de la conexión real antes de `RefreshDatabase`: si no es `financiera_pruebas`, abortan antes de borrar tablas. Para los comandos manuales se verificó también la ausencia de configuración cacheada y el destino efectivo de la conexión. Este control no sustituye la revisión del destino antes de ejecutar comandos destructivos fuera de las pruebas.

## 12. Alineación de referencias de auditoría

El 2026-11-12 se aprobó alinear las referencias a usuarios con el sufijo `_id`: `registrado_por_id`, `creado_por_id`, `ejecutado_por_id` y `subido_por_id`. Se editaron las migraciones originales; no se modificó la base local de la aplicación. Las pruebas del esquema ahora se declaran en Pest y agregan una regresión de las referencias de auditoría.

Este primer corte es solo el baseline de esquema. La adaptación de sus consumidores está preparada para los siguientes commits de la cadena local; no se entrega como aplicación completa ni se publica por separado. La revisión histórica no cubre estas modificaciones posteriores.

La clasificación grupal `vencida` requiere que una cuota vencida conserve capital o interés pendiente. Una cuota liquidada con estado atrasado no vence al grupo. La regresión incluye el caso liquidado y el vencido con saldo real; el esquema conserva 25 casos y 204 aserciones.
