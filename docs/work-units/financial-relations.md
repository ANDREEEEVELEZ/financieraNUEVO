# Unidad: relaciones financieras del préstamo

## Alcance

Esta unidad reemplaza los modelos basados en `prestamo_individual` y
`cuotas_grupales` por el contrato que exige el esquema aprobado de 18 tablas:

- `Prestamo` pertenece a `Grupo`, `Cliente`, `Asesor` y `ProductoFinanciero`.
- Un préstamo grupal no tiene `cliente_id`; uno individual no tiene `grupo_id`.
  La exclusividad la garantiza `chk_prestamos_dueno`, no el modelo.
- `Participacion` une un préstamo con cada cliente y es el único camino hacia
  las cuotas atómicas.
- `CuotaIndividual` pertenece a una participación. No existe una cuota
  individual sin participación.
- `Mora` pertenece a una cuota individual y guarda un snapshot: `monto_mora`,
  `dias_atraso` y `fecha_calculo`.
- `ProductoFinanciero` define tipo, tasas, plazos y montos del contrato.

## API de modelos

### Prestamo

Relaciones: `grupo`, `cliente`, `asesor`, `productoFinanciero`,
`participaciones`, `cuotas` (`hasManyThrough` de `CuotaIndividual` a través de
`Participacion`), `pagos` e `historial`.

Estados (`App\Enums\EstadoPrestamo`, valores en minúsculas, casos PascalCase):
`Pendiente`, `Observado`, `Aprobado`, `Firmado`, `Activo`, `Finalizado`,
`Rechazado`, `Cancelado`.

Montos y tasas usan casts `decimal:2` y `decimal:3`. Nunca se hacen cálculos de
dinero con `float`; los servicios consumen los strings decimales y el motor SQL
suma el componente correspondiente.

### Participacion

Relaciones: `prestamo`, `cliente`, `cuotas`. `monto_participacion` es
`decimal:2`.

### CuotaIndividual

Relaciones: `participacion`, `detallesPago` (`DetallePago`), `mora`.
Estados (`App\Enums\EstadoCuota`): `Pendiente`, `Pagada`, `Vencida`,
`Cancelada`.

`monto_total` es una columna generada por MySQL
(`monto_capital + monto_interes`); no se asigna desde PHP.

### Mora

Relación: `cuotaIndividual`. Estados (`App\Enums\EstadoMora`): `Pendiente`,
`ParcialmentePagada` (`parcialmente_pagada`), `Pagada`.

El modelo no calcula mora automáticamente. Retiro explícito del algoritmo
anterior:

- Antes: `monto_mora = integrantes_del_grupo * dias_atraso * S/ 1`, recalculado
  al leer y dependiente del conteo de integrantes del grupo.
- Ahora: el algoritmo de mora del producto no está definido. La mora persistida
  es un snapshot que solo cambia cuando un servicio autorizado lo actualiza.
  Leer `monto_mora`, `dias_atraso` o `fecha_calculo` no altera la fila.
- `CuotaGrupal` ya no es una tabla escribible: es la vista de solo lectura
  `v_cuotas_grupales`, que agrega las cuotas atómicas por préstamo y número de
  cuota.

### PrestamoHistorial

Append-only. Se crea una fila por transición de estado; `actor_id` queda nulo
cuando la transición la origina el sistema. Las actualizaciones y eliminaciones
de instancia y en bloque lanzan `LogicException`.

### ProductoFinanciero

Define `tipo` (`grupal` o `individual`) y los límites del contrato. El tipo del
producto debe coincidir con el tipo del préstamo; la FK compuesta
`(producto_financiero_id, tipo)` lo exige en base de datos.

## Vistas y solo lectura

`CuotaGrupal` mapea `v_cuotas_grupales`. No declara clave primaria artificial:
la identidad lógica es `(prestamo_id, numero_cuota)`. Todas las escrituras
(`save`, `delete`, `update` en bloque, `delete` en bloque) están bloqueadas.
`PrestamoHistorial` comparte `ReadOnlyBuilder` para bloquear escrituras masivas.

`DomainModel` sigue siendo la base de las entidades con `estado`. Préstamos,
cuotas, pagos y caja rechazan `delete()`: una baja genérica no puede cancelar un
préstamo desembolsado, condonar deuda ni revertir efectivo sin autorización.
La anulación de pagos pasa por `PagoService`; los ajustes y la cancelación del
préstamo requieren sus casos de uso explícitos. El historial y la caja son
append-only, con bloqueo de actualizaciones, incrementos, upserts y borrados
por las APIs Eloquent expuestas; SQL directo queda fuera de esa protección.

## Factories

- `ProductoFinancieroFactory`: importes deterministas en string, estados
  `vigente`; `grupal()` e `individual()` ajustan integrantes y tipo.
- `PrestamoFactory`: estado inicial `pendiente`, importes deterministas;
  `aprobado()` y `activo()` completan los hitos de aprobación y desembolso;
  `individual()` cambia tipo, producto y dueño.
- `ParticipacionFactory`, `CuotaIndividualFactory` y `MoraFactory`: estados
  iniciales `activa`, `pendiente` y `pendiente`, con montos en string.

Se retiraron `PrestamoIndividualFactory` y `CuotasGrupalesFactory`: sus tablas y
columnas ya no existen y no se mantienen alias de lectura.

## Pruebas

- `tests/Unit/PrestamoTest.php`: propiedad grupal, participaciones hacia cuotas
  atómicas, lectura agregada de la vista, ausencia de generación de cuotas o
  caja al crear y aprobar, y los ocho estados.
- `tests/Unit/MoraTest.php`: relación atómica, snapshot exacto, snapshot
  congelado en estado pagado y lecturas que no modifican fecha ni días.
- `tests/Feature/FinancialRelationsTest.php`: relaciones completas, enums,
  producto coherente con el tipo de préstamo, vista de solo lectura,
  historial append-only con actor nulo y ausencia de columnas antiguas.

La generación de cuotas al desembolsar y la finalización del préstamo pertenecen
al servicio de pagos del padre, no a esta unidad.
