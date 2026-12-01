# Esquema

Fuente única del **esquema de datos**: tablas, columnas, relaciones, baseline y
convenciones. La decisión y su porqué están en
[ADR 0001](adr/0001-modelo-de-prestamos.md). Las reglas de negocio están en
`docs/dominio/`.

Este documento describe el esquema **objetivo** y, cuando difiere, el estado real
de las migraciones. Si el código y este archivo se contradicen, gana el código y
el archivo se corrige en el mismo commit.

## 1. Estado del baseline

18 tablas de dominio migradas más la vista `v_cuotas_grupales`. El objetivo son
**19 tablas**. Delta pendiente, que se aplica editando las migraciones creadoras
(no con `ALTER`):

| Pendiente | Origen |
|---|---|
| Crear `tramos_credito` (n.º 7 del orden) | ADR 0004 |
| `clientes.asesor_id` y `prestamos.asesor_id` a `NOT NULL` | ADR 0007 |
| Agregar `creado_por_id`, `asesor_desde`, `asesor_asignado_por_id` a `clientes` y `grupos` | ADR 0007 |
| Agregar `asesor_origen_id` a `prestamos` | ADR 0007 |
| Agregar `periodo_tasa_interes` y `tipo_calculo_interes` a `producto_financiero` y `prestamos` | ADR 0005 |
| `pagos.codigo_operacion`: `unique()` en lugar de `index()` | ADR 0008 |
| `producto_financiero.estado`: default `activo`, no `vigente` | ADR 0009 |

`migrate:fresh --seed` sobre `financiera_pruebas` es el criterio de cierre del
esquema. La base local de la aplicación no se migra en esta etapa.

## 2. DER

```mermaid
erDiagram
    personas ||--o| asesores : "es"
    personas ||--o| clientes : "es"
    asesores ||--o{ grupos : "atiende"
    asesores ||--o{ clientes : "atiende"
    asesores ||--o{ prestamos : "a cargo u origen"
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
    moras ||--o| ajuste_deuda : "condona"
    cuota_individual ||--o{ ajuste_deuda : "ajusta"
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
        bigint asesor_id FK
        bigint creado_por_id FK
        date asesor_desde
        bigint asesor_asignado_por_id FK
        string infocorp
        int ciclo
        string elegibilidad
        string motivo_no_apto
        date castigo_hasta
        bigint elegibilidad_por_id FK
        string actividad
        string estado
    }
    grupos {
        bigint id PK
        bigint asesor_id FK
        bigint creado_por_id FK
        date asesor_desde
        bigint asesor_asignado_por_id FK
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
        string periodo_tasa_interes
        string tipo_calculo_interes
        decimal tasa_mora
        string tipo_calculo_mora
        decimal mora_fija_diaria
        string frecuencia_pago
        int plazo_min_cuotas
        int plazo_max_cuotas
        decimal monto_min
        decimal monto_max
        int integrantes_min
        int integrantes_max
        int max_prestamos_activos_por_cliente
        int dias_recuperacion
        bool permite_retanqueo
        int max_cuotas_retanqueo
        bool permite_retanqueo_en_mora
        date vigencia_desde
        date vigencia_hasta
        string estado
    }
    tramos_credito {
        bigint id PK
        int ciclo UK
        decimal monto_min
        decimal monto_max
        int plazo_min_cuotas
        int plazo_max_cuotas
        int max_atraso_cuota_dias
        int max_atraso_total_dias
        bool requiere_pago_integro
        string estado
    }
    prestamos {
        bigint id PK
        bigint producto_financiero_id FK
        bigint grupo_id FK
        bigint cliente_id FK
        bigint asesor_id FK
        bigint asesor_origen_id FK
        string tipo
        decimal monto_solicitado
        decimal monto_aprobado
        decimal monto_final
        decimal tasa_interes
        string periodo_tasa_interes
        string tipo_calculo_interes
        decimal tasa_mora
        string tipo_calculo_mora
        decimal mora_fija_diaria
        string frecuencia_pago
        int numero_cuotas
        date fecha_solicitud
        date fecha_aprobacion
        date fecha_firma
        date fecha_desembolso
        string origen
        bigint prestamo_origen_id FK
        int ciclo_evaluado
        bool graduo
        timestamp evaluado_en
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
        bigint mora_id FK
        bigint cuota_individual_id FK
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

> `prestamos.grupo_id` y `prestamos.cliente_id` son excluyentes: uno obligatorio,
> el otro `NULL` (`chk_prestamos_dueno`). El diagrama no puede dibujar la
> exclusión; la garantiza el motor.

## 3. Tablas fuera del baseline

| Tabla | Motivo |
|---|---|
| `cuotas_grupales` | derivable con `SUM` → vista |
| `reagrupaciones` | derivable de `grupo_cliente` + `prestamos.origen` |
| `subcategorias` | `categorias.parent_id` alcanza |
| `ingresos` / `egresos` | unificadas en `movimiento_financiero` |
| `audit_logs` | auditoría transversal diferida |
| `cliente_scoring` | feature futura, sin lector hoy |
| `metas_mensuales` | feature futura, sin lector hoy |
| `metricas_diarias` | es una vista, no una tabla |

Criterios para la próxima tabla:

1. Si se deriva con un `SUM`, es vista.
2. Si el evento tiene dinero o responsable propio, es tabla.
3. Si su ausencia sólo obliga a un `JOIN` más, no se crea.

## 4. Parámetros del producto

Todo lo configurable por `super_admin` vive en `producto_financiero`:

| Parámetro | Ejemplo | Por qué |
|---|---|---|
| `frecuencia_pago` | `semanal` | define la fecha de cada cuota |
| `plazo_min_cuotas` / `plazo_max_cuotas` | 8 / 16 | el plazo se expresa en **cuotas**, no en meses |
| `monto_min` / `monto_max` | 500 / 5000 | rango de la solicitud |
| `integrantes_min` / `integrantes_max` | 4 / 6 | sólo aplica a `tipo = grupal`; `NULL` en individual |
| `max_prestamos_activos_por_cliente` | 1 | **por producto**: habilita `grupal-emprendedor` + `independiente` + `extension-independiente` a la vez, nunca dos del mismo |
| `dias_recuperacion` | 60 | umbral para declarar recuperación (no es estado) |
| `tasa_interes` / `periodo_tasa_interes` / `tipo_calculo_interes` | 3,500 / `semanal` / `flat` | puntos porcentuales por período; se copian al préstamo (ADR 0005) |
| `tasa_mora` / `tipo_calculo_mora` / `mora_fija_diaria` | 1 % / `fijo_por_dia` / 1,00 | se copian al préstamo (ADR 0003) |
| `vigencia_desde` / `vigencia_hasta` | 2026-03-01 / 2026-06-30 | campaña = producto con ventana de vigencia |
| `estado` | `activo` / `inactivo` | ciclo de vida del catálogo; «vigente» se deriva de la vigencia (ADR 0009) |

`max_prestamos_activos_por_cliente` se valida al aprobar y se revalida al
desembolsar, dentro de una transacción con bloqueo por cliente. El baseline
incorpora relaciones e índices; la regla de servicio se implementa con el flujo
de originación.

`clientes.ciclo` lo valida el servicio, no una FK: el tramo vigente depende de
`tramos_credito.estado`, no sólo de la existencia de la fila (ADR 0004).

## 5. Baseline de migraciones

19 tablas de dominio en orden de dependencia. Un archivo por tabla, sin
migraciones posteriores de parche. Se conserva la infraestructura (`users`,
`sessions`, `cache`, `jobs`, permisos).

```text
 1. personas
 2. asesores
 3. clientes
 4. grupos
 5. grupo_cliente
 6. producto_financiero
 7. tramos_credito
 8. prestamos
 9. participaciones
10. cuota_individual
11. pagos
12. detalles_pago
13. moras
14. ajuste_deuda
15. separaciones_clientes
16. documentos
17. categorias
18. movimiento_financiero
19. prestamo_historial
+ VIEW v_cuotas_grupales
```

## 6. Convenciones

- **Base de datos:** `snake_case` en minúsculas (`pendiente`, `en_mora`). Los
  valores de estado son datos, no identificadores.
- **PHP:** enum `PascalCase` (`EstadoPrestamo::Pendiente`) casteado en el modelo.
  Un estado inválido falla al escribir, no tres pantallas después.
- **Toda entidad tiene `estado`** y **nunca se borra físicamente**.
- **Excepción documentada:** `prestamo_historial` es append-only y no lleva
  `estado`; sus filas no se editan ni se borran, ni física ni lógicamente.

## 7. Precisiones del esquema implementado

- Los `CHECK` se declaran con SQL estático en la misma migración creadora:
  Laravel no ofrece `Blueprint::check()`. No introduce archivos `ALTER`.
- La FK compuesta `(producto_financiero_id, tipo)` exige que el préstamo
  corresponda al tipo de producto. El dueño exclusivo y los ocho estados de
  préstamo también se validan en MySQL, con comparación sensible a mayúsculas.
- `cuota_individual.monto_total` es una columna generada (`capital + interés`),
  no un total editable. Estados: `pendiente`, `pagada`, `vencida`, `cancelada`;
  en cuotas, `cancelada` significa condonación completa del remanente.
- `pagos.estado` admite `registrado` y `anulado`; `detalles_pago.estado`,
  `activo` y `anulado`. Un pago o detalle anulado no reduce saldo.
- `v_cuotas_grupales` produce una fila por préstamo grupal y número de cuota. Si
  divergen fechas individuales, muestra la más temprana y conserva las originales
  en las cuotas. Separa capital/interés pagados de condonados y no convierte
  condonación en efectivo cobrado. La mora no integra ese saldo. Una cuota
  grupal cerrada con alguna condonación se muestra `cancelada`.
- `moras` tiene una fila de devengo actual por cuota, no una bitácora diaria.
  `movimiento_financiero.monto` es una magnitud positiva: `tipo` define ingreso o
  egreso. `referencia_tipo`/`referencia_id` no son FKs polimórficas verificadas
  por MySQL; su integridad corresponde al servicio.
- Las columnas opcionales de identificación, domicilio y datos del cliente se
  conservan; el DER muestra el núcleo, no todos los atributos.
- El seeder crea dos productos base de prueba (`IND-BASE`, `GRU-BASE`) con
  condiciones explícitas (ADR 0009); no son tasas comerciales definitivas.
- El baseline no agrega `deleted_at`: la baja lógica se expresa con `estado`. Las
  FKs restrictivas evitan cascadas, pero no prohíben por sí solas borrar una fila
  sin dependientes; esa prohibición necesita controles de aplicación y permisos
  de base de datos.

## 8. Contrato de integración

Mapa histórico de la migración de consumidores. Se conserva para leer commits
anteriores; el trabajo pendiente vive en `docs/backlog/`.

| Antes | Después | Consecuencia |
|---|---|---|
| `prestamo_individual` / `PrestamoIndividual` | `participaciones` / `Participacion` | Migrar relaciones, formularios anidados, cartilla y factories; no basta cambiar `$table` porque desaparecen importes derivados. |
| `cuotas_grupales` editable | `cuota_individual` + `v_cuotas_grupales` de lectura | Las escrituras apuntan a cuotas atómicas. La vista no tiene observer, factory de escritura ni acciones editar/borrar. |
| `cuotaGrupal.prestamo.grupo` desde `Pago` | `prestamo.grupo` | Migrar autorización de cartera, filtros y PDFs, contemplando préstamos individuales sin grupo. |
| `detalles_pago.prestamo_individual_id` | `detalles_pago.cuota_individual_id` | Cada imputación identifica una cuota y su cliente mediante la participación. |
| `moras.cuota_grupal_id` | `moras.cuota_individual_id` | Calcular y cobrar mora por deudor; agrupar sólo para lectura. |
| `estado_cliente`, `estado_asesor`, `estado_grupo`, `estado_grupo_cliente`, `estado_pago` | `estado` en cada entidad de dominio | Actualizar `$fillable`, casts, scopes, filtros, validación y políticas. |
| `DNI`, `nombre_grupo`, `nombre_categoria` | `dni`, `nombre`, `nombre` | Actualizar formularios, búsquedas, exports y factories; no mantener columnas duplicadas. |
| `monto_prestado_total`, `cantidad_cuotas`, `frecuencia` | tres montos, `numero_cuotas`, `frecuencia_pago` | Usar el monto de la etapa correcta, no un accessor de compatibilidad. |
| `ingresos`, `egresos`, `subcategorias` | `movimiento_financiero`, `categorias.parent_id` | Reemplazar recursos y relaciones; conservar la referencia al hecho de origen. |

## 9. Verificación del esquema

Condiciones que debe cumplir la entrega, no cifras copiadas:

- `migrate:fresh --seed`, rollback y reaplicación limpios sobre
  `financiera_pruebas`.
- Restricciones verificadas en MySQL: dueño exclusivo, montos, unicidad y FKs.
- `BaselineSchemaTest` en verde, incluida la comprobación del destino de la
  conexión antes de `RefreshDatabase`.
- `vendor/bin/pint --test` sobre migraciones y test del esquema.

El resultado vigente de la suite completa y el detalle por unidad están en
`docs/work-units/core-integration.md`. No se duplican acá para que no driften.
