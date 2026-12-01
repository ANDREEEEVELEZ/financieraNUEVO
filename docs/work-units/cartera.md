# Unidad: cartera (personas, asesores, clientes y grupos)

- **Rama:** `feat/schema-baseline`
- **Alcance:** modelos `Persona`, `Asesor`, `Cliente`, `Grupo`, `GrupoCliente`,
  base `DomainModel`, enum `EstadoRegistro`, factories, servicio de membresía y
  pruebas de la cartera.
- **Fuera de alcance:** migraciones, ADR, recursos Filament, modelos financieros,
  préstamos, pagos, separaciones y rescates.

## 1. Contrato de esquema aplicado

| Antes | Después |
|---|---|
| `personas.DNI` | `personas.dni` |
| `clientes.estado_cliente` | `clientes.estado` |
| `asesores.estado_asesor` | `asesores.estado` |
| `grupos.nombre_grupo` | `grupos.nombre` |
| `grupos.calificacion_grupo` | `grupos.calificacion` |
| `grupos.estado_grupo` | `grupos.estado` |
| `grupo_cliente.estado_grupo_cliente` | `grupo_cliente.estado` |
| `grupos.numero_integrantes` | no se almacena; se cuenta desde `grupo_cliente` |

No se agregaron alias de columnas. Los valores de estado son minúsculas
(`activo`, `inactivo`) y se castean con `App\Enums\EstadoRegistro`.

## 2. Base de dominio

`App\Models\DomainModel` extiende `Model`, usa `HasFactory` y concentra la
política de baja:

- `delete()` retira la fila: escribe `estado = inactivo` y conserva el registro.
- `forceDelete()` lanza `LogicException`.
- `DomainBuilder::delete()` y `DomainBuilder::forceDelete()` lanzan
  `LogicException` para bloquear borrados masivos por Eloquent.
- No hay `SoftDeletes` ni scope global de activos: el historial sigue visible.
- El SQL directo (`DB::table()->delete()`) no se intercepta globalmente; queda
  fuera del contrato de aplicación.
- `newEloquentBuilder()` se declara `public` porque Laravel 12 lo define así.
- Un modelo con otro enum de estado debe sobrescribir `retire()`; los modelos
  financieros del padre pueden hacerlo sin cambiar la base.

## 3. Relaciones de membresía

- `Grupo::clientes()`: integrantes actuales (`fecha_salida` nula).
- `Grupo::exIntegrantes()`: integrantes con `fecha_salida`.
- `Grupo::todosLosIntegrantes()`: historial completo.
- `Cliente::grupos()`: historial completo.
- `Cliente::gruposActuales()` y `Cliente::gruposAnteriores()`: separación
  explícita actual/anterior.
- `Grupo::getNumeroIntegrantesRealAttribute()` cuenta integrantes actuales; no
  existe contador persistido.
- Los scopes `visiblePorUsuario()` fallan cerrado con `whereRaw('1 = 0')` cuando
  el usuario no tiene rol autorizado o no tiene asesor asociado.

## 4. Servicio de membresía

`App\Services\GrupoMembershipService`:

```php
addMember(Grupo $grupo, Cliente $cliente, ?string $fechaIngreso = null, ?string $rol = null): GrupoCliente
removeMember(Grupo $grupo, Cliente $cliente, ?string $fechaSalida = null): GrupoCliente
removeMembers(Grupo $grupo, array $clientIds, ?string $departureDate = null): void
transferMember(Grupo $origen, Grupo $destino, Cliente $cliente, ?string $fechaSalida = null): GrupoCliente
```

Invariantes:

- Todo cambio corre dentro de `DB::transaction`.
- La baja y la transferencia cierran la membresía con `fecha_salida` y
  `estado = inactivo`; no se borra la fila ni se usa `detach()`.
- La transferencia crea una membresía nueva en el destino. Si el cliente ya
  tuvo una membresía histórica allí, esa fila se conserva.
- No se escribe `numero_integrantes`; el estado del grupo se desactiva cuando
  queda sin integrantes actuales.
- Un cliente no puede pertenecer a dos grupos activos.
- No se remueve ni transfiere al líder si quedan otros integrantes.
- Se bloquean cambios cuando el grupo tiene préstamos no terminales:
  `pendiente`, `observado`, `aprobado`, `firmado`, `activo`. Los terminales
  `finalizado`, `rechazado` y `cancelado` no bloquean.
- Los roles canónicos son `lider` y `miembro`; `GrupoCliente::isLeader()` tolera
  el valor legado `Líder Grupal` para no romper datos existentes.

## 5. Pruebas

Ejecutadas con la base `financiera_pruebas` y lock compartido:

```bash
flock /tmp/opencode/ec-baseline/tests.lock php artisan test \
  tests/Unit/AsesorTest.php tests/Unit/ClienteTest.php tests/Unit/GrupoTest.php \
  tests/Feature/GestionIntegrantesTest.php tests/Feature/DomainDeletionTest.php
```

Resultado: **35 pruebas, 115 aserciones, todas verdes**. Cubren creación,
casts de estado, baja lógica, bloqueo de borrado físico, historial actual/anterior,
alta repetida, líder, transferencia transaccional y bloqueo por estado de préstamo.

## 6. Integración pendiente (unidades del padre)

Métodos legados eliminados de `Grupo` y sus llamadas exactas:

| Llamada | Archivo |
|---|---|
| `removerCliente()` | `app/Filament/Dashboard/Resources/GrupoResource/Pages/EditGrupo.php:81` |
| `transferirClienteAGrupo()` | `app/Filament/Dashboard/Resources/GrupoResource/Pages/EditGrupo.php:114` |
| `removerCliente()` | `app/Filament/Dashboard/Resources/GrupoResource/Pages/ListGrupos.php:116` |
| `transferirClienteAGrupo()` | `app/Filament/Dashboard/Resources/GrupoResource/Pages/ListGrupos.php:250` |

También se retiró el método vacío `Grupo::integrantes()` y el método
`sincronizarEstadoPorPrestamoPrincipal()`; no tienen llamadas activas en
`app/`. Las acciones de UI que escriben el pivote directamente deben pasar al
servicio:

- `app/Filament/Dashboard/Resources/GrupoResource/Actions/RetirarClienteAction.php:36`
  actualiza `estado_grupo_cliente` y `fecha_salida` directamente.
- `app/Filament/Dashboard/Resources/GrupoResource/Pages/EditGrupo.php:40,48`
  y `:197-232` usan `estado_grupo_cliente` y roles con mayúsculas.
- `app/Filament/Dashboard/Resources/GrupoResource/Pages/CreateGrupo.php:56-58`
  escribe el pivote con el esquema anterior.
- `app/Filament/Dashboard/Resources/GrupoResource.php:390` escribe
  `estado_grupo_cliente` en masa.

Campos anteriores que la UI aún consume: `estado_cliente`, `estado_asesor`,
`estado_grupo`, `nombre_grupo`, `DNI` y `numero_integrantes`. El modelo
`Prestamo` ya fue adaptado por la unidad financiera del padre.

Los modelos financieros que extiendan `DomainModel` conservan la protección de
borrado, pero deben sobrescribir `retire()` si su `estado` usa otro enum.

## 7. Cortes de commit sugeridos

1. `feat(cartera): adaptar modelos y factories al esquema aprobado`
   (`EstadoRegistro`, `DomainModel`, `DomainBuilder`, modelos y factories).
2. `feat(cartera): agregar servicio transaccional de integrantes`
   (`GrupoMembershipService`, pruebas de gestión y membresía).
3. `test(cartera): cubrir baja lógica y bloqueo de borrado físico`
   (`DomainDeletionTest`).
4. `docs(cartera): documentar contrato e integración pendiente`
   (este archivo).

## 8. Recursos Filament de la cartera

Esta sección reemplaza la integración pendiente de la sección 6.

### 8.1 Alcance implementado

- `AsesorResource`, `ClienteResource` y `GrupoResource` con sus páginas
  `List`, `Create` y `Edit`.
- `app/Policies/{AsesorPolicy,ClientePolicy,GrupoPolicy}` con reglas de
  cartera y `super_admin`.
- `ClienteStatsWidget` y las acciones de cabecera de `GrupoResource`.
- `tests/Feature/CarPersonalResourcesTest.php`.

### 8.2 Persistencia real

- `CreateAsesor`/`EditAsesor` crean y actualizan `Persona` y `User` de forma
  explícita; ya no se apoya en `relationship()` para una FK `persona_id`
  obligatoria. El rol `Asesor` se asigna al crear o reactivar.
- `CreateCliente`/`EditCliente` crean y actualizan `Persona` y asignan
  `asesor_id`. Un asesor autenticado siempre queda como responsable de su
  propio registro; un administrador elige un asesor activo.
- `CreateGrupo` persiste `nombre`, `fecha_registro`, `calificacion`,
  `asesor_id` y `estado`. Los integrantes iniciales y el líder se registran
  con `GrupoMembershipService::addMember()` usando los roles `lider` y
  `miembro`. El mínimo genérico es 2 integrantes; `integrantes_min/max` del
  producto financiero no se aplica a la creación de grupos.
- `EditGrupo` persiste solo los datos del grupo. La membresía se gestiona con
  acciones explícitas (`Agregar`, `Remover`, `Transferir`) que llaman al
  servicio y nunca escriben el pivote directamente.

### 8.3 Autorización en tiempo de ejecución

- Las políticas se aplican en cada página y acción. `ListRecords` exige
  `viewAny`, `CreateRecord` exige `create` y `EditRecord` exige `update`.
- Las acciones de estado y membresía llaman a `Gate::authorize('update', ...)`
  dentro del cierre, no solo ocultan el botón.
- Un `Asesor` solo alcanza clientes y grupos cuyo `asesor_id` coincide con su
  perfil, y las consultas usan `visiblePorUsuario()`. Sin perfil de asesor el
  resultado es vacío y la política falla cerrado.
- `super_admin`, `Jefe de operaciones` y `Jefe de creditos` ven la cartera
  completa. Crear asesores, clientes y grupos queda limitado a
  `super_admin`, `Jefe de operaciones` y al asesor dueño de su cartera.
- `AsesorPolicy::viewAny()` es falso para el rol `Asesor`: el catálogo de
  asesores no forma parte de su cartera.

### 8.4 Estado y baja lógica

- No quedan `DeleteAction`, `DeleteBulkAction` ni borrados físicos. Las
  acciones `Inactivar`/`Activar` escriben `estado` con `EstadoRegistro`.
- Inactivar un asesor exige que no tenga grupos asignados y desactiva su
  `User`. Inactivar un grupo cierra sus membresías actuales con
  `fecha_salida` y deja el grupo en `inactivo`; se bloquea si existen
  préstamos no terminados.
- El número de integrantes no se almacena: se cuenta desde `grupo_cliente`.

### 8.5 Funcionalidad retirada o reemplazada

- Se eliminó `GrupoResource/Actions/RetirarClienteAction.php`. La validación
  de deuda por cliente se reemplazó por la regla del servicio: un grupo con
  préstamos no terminados no admite cambios de integrantes.
- Se eliminó la acción `Imprimir Contratos` de `ListGrupos`: la ruta
  `contratos.grupo.imprimir` ya no existe; los contratos se imprimen por
  préstamo (`contratos.prestamos.imprimir`).
- La sincronización masiva del selector `clientes` en `EditGrupo` se
  reemplazó por acciones de alta, baja y transferencia. Se conserva la
  funcionalidad, pero cada operación es transaccional y auditada por el
  servicio.
- Al reactivar un asesor ya no se copian permisos del rol al usuario con
  `syncPermissions()`; el usuario recibe el rol y sus permisos se resuelven
  desde el rol.
- Se retiraron los alias `estado_cliente`, `estado_asesor`, `estado_grupo`,
  `estado_grupo_cliente`, `nombre_grupo`, `calificacion_grupo`,
  `persona.DNI` y el contador `numero_integrantes`.

### 8.6 Pruebas de la unidad de UI

```bash
flock /tmp/opencode/ec-baseline/tests.lock php artisan test \
  tests/Feature/CarPersonalResourcesTest.php
```

Resultado: **13 pruebas, 69 aserciones, todas verdes**. Cubren creación real
de asesor, cliente y grupo; cartera visible por asesor; acceso denegado a
cartera ajena; acceso de `super_admin`; inactivación lógica de cliente;
mínimo de integrantes; y remoción de integrante vía servicio.

Suite completa: **115 pruebas, 544 aserciones, todas verdes**.

### 8.7 Corrección de límites de la unidad P2

- `AsesorService` coordina la creación y edición de persona, cuenta y asesor,
  sus cambios de estado y la asignación del rol existente. Los recursos y
  páginas conservan la autorización, los formularios y las notificaciones.
  `user.name` y `user.email` tienen un límite de 255 caracteres.
- `GrupoMembershipService` concentra el retiro del grupo y la reasignación
  de asesor. El retiro conserva las membresías históricas y procesa al líder
  después de los demás integrantes. `addMember()` rechaza los cinco estados
  de préstamo no terminales, además de las membresías duplicadas.
- La transferencia desde `EditGrupo` autoriza tanto el grupo de origen como
  el de destino antes de modificar membresías o cartera. Las opciones del
  formulario no sustituyen esa autorización.
- `GestionIntegrantesTest` usa Pest y conserva los 13 casos originales, sus
  datasets y la protección previa al refresco de `financiera_pruebas` mediante
  el trait `GuardsTestDatabase`. Los casos adicionales cubren las restricciones
  y la conservación de comportamiento de esta corrección.

Comprobaciones focalizadas de la corrección:

```bash
flock /tmp/opencode/ec-baseline/tests.lock php artisan test \
  tests/Feature/AsesorOrchestrationTest.php \
  tests/Feature/GestionIntegrantesTest.php \
  tests/Feature/CarPersonalResourcesTest.php
```

Los recuentos anteriores de este documento corresponden a verificaciones
históricas. La evidencia del candidato P2 actual se registra en
`odd/tasks/core-baseline-integration.md`; no representa una aplicación
completamente integrada ni una revisión nativa aprobada.

### 8.8 Flujos de clientes y creación/edición de grupos

- `ClienteService` coordina las escrituras de `Persona` y `Cliente` en una
  transacción. Las páginas de creación y edición delegan la persistencia;
  el asesor autenticado no puede asignar ni trasladar clientes a otra cartera.
- La existencia y el estado activo del asesor se validan en los schemas de
  clientes, grupos y la acción de reasignación, antes de persistir cambios.
  Las validaciones de integrantes y líder permanecen en el schema de grupo;
  las invariantes de membresía siguen aplicándose en el servicio.
- La creación del grupo y sus membresías iniciales usa una transacción de
  `GrupoMembershipService::createGroup()`, que reutiliza `addMember()`.
- Guardar un cambio de asesor desde la edición normal reutiliza
  `changeAdvisor()`: actualiza al grupo y a sus integrantes actuales, sin
  reasignar integrantes históricos. La misma operación de servicio se usa
  desde la acción masiva.

Las regresiones de estos límites están en `ClienteWorkflowTest` y
`GrupoWorkflowTest`. Incluyen formularios reales, rechazos sin escrituras
parciales, conservación de cartera y reasignación de integrantes actuales.

### 8.9 Invariantes en los límites de servicio

- `GrupoMembershipService::updateGroup()` coordina la transacción completa
  de edición del grupo y reutiliza `changeAdvisor()` cuando corresponde.
  La página de edición solo delega esa operación.
- `AsesorService::setActive()` rechaza la inactivación si queda cualquier
  grupo asignado, activo o inactivo, antes de modificar el asesor o su cuenta.
  Las acciones individuales, masivas y de edición presentan o contabilizan
  el rechazo; no vuelven a implementar la consulta de negocio.
- `AsesorServiceTest` comprueba el rechazo desde el servicio sin pasar por
  Filament, la igualdad del estado persistido tras rechazarlo y la baja
  permitida cuando no hay grupos asignados.
- Los helpers de prueba de cartera usan los nombres operativos
  `createPortfolio` y `createSuperAdmin`; se conservan los nombres de dominio
  y los datos de sus fixtures.

### 8.10 Reasignación individual y remoción por lotes

- `ClienteService::update()` rechaza el cambio individual de `asesor_id`
  mientras exista una membresía con `fecha_salida` nula, incluso si el grupo
  está inactivo. Se rechaza antes de escribir datos de persona o cliente;
  `EditCliente` presenta el motivo en el campo de asesor, sin duplicar la
  consulta de negocio ni convertir el rechazo en un error de servidor.
- Se pueden editar los demás datos del cliente, mantener el mismo asesor y
  reasignar al cliente cuando solo queden membresías históricas. Reasignar
  el grupo completo sigue actualizando a sus integrantes actuales.
- `GrupoMembershipService::removeMembers()` reutiliza `removeMember()` dentro
  de una transacción exterior y respeta el orden recibido. Si falla una baja
  posterior, se revierten también las anteriores; las membresías no se borran.
  `ListGrupos` conserva la autorización y las notificaciones, pero no coordina
  la transacción ni el bucle de bajas.
- Rescatar a buenos pagadores requerirá un flujo específico que defina la
  responsabilidad sobre la deuda grupal y preserve el historial. Este bloqueo
  no cancela, separa ni transfiere deuda y no implementa ese flujo futuro.

### 8.11 Concurrencia, fechas y reactivación explícita

- Las escrituras de membresía bloquean primero los grupos por identificador
  ascendente y después los clientes por identificador ascendente. Los lotes
  adquieren los bloqueos de todos sus clientes antes de procesar las filas;
  el orden funcional del lote no cambia. Las consultas de membresía usan
  lecturas actuales con bloqueo, no una instantánea anterior de la transacción.
  La edición individual del cliente participa con el bloqueo de su propia fila.
- Dos grupos distintos no pueden dar de alta simultáneamente al mismo cliente.
  La prueba de dos procesos usa únicamente `financiera_pruebas`: confirma las
  fixtures para hacerlas visibles, controla ambas conexiones mediante canales
  y restaura el aislamiento de `RefreshDatabase`. No usa la base de aplicación.
- `activateGroup()` exige dos integrantes distintos, activos y pertenecientes
  a la cartera del grupo, y un líder seleccionado entre ellos. Crea filas de
  membresía nuevas sin modificar las históricas. `activateGroups()` aplica el
  mismo flujo de forma atómica a todos los grupos del lote.
- Las acciones de reactivación en edición, fila y lote piden integrantes,
  líder y fecha de ingreso. El lote configura esos datos para cada grupo y
  solo acepta los grupos seleccionados y autorizados. Ya no basta con cambiar
  `estado` para activar un grupo vacío.
- La baja y la transferencia rechazan una salida anterior al ingreso; una
  salida en la misma fecha es válida. La regla se aplica en el servicio y en
  los cuatro formularios correspondientes. El mínimo de fecha del lote es
  el ingreso más reciente de sus integrantes seleccionados.
- El selector de asesor del grupo es reactivo para actualizar sus clientes
  disponibles. Activar un asesor desde edición también asigna el rol `Asesor`,
  igual que las acciones de lista y lote.
- No fue necesario crear un seeder nuevo. Solo se ajustaron fixtures de prueba
  cuya fecha de ingreso implícita hacía frágil una salida con fecha fija.
