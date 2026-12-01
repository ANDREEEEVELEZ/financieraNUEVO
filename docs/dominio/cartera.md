# Cartera — persona, asesor y cliente

- **Tablas:** `personas`, `asesores`, `clientes`, `users`
- **Modelos:** `App\Models\Persona`, `Asesor`, `Cliente`, `User`
- **Enum:** `EstadoRegistro` (`activo` / `inactivo`)
- **Contexto:** `app/Dominio/Cartera`

## 1. Identidad

| Entidad | Clave | Regla |
|---|---|---|
| `personas` | `dni` único | Datos personales base. `persona_id` es 1:1 con asesor y con cliente |
| `asesores` | `codigo_asesor` único | `persona_id` + `user_id` obligatorios |
| `clientes` | `persona_id` | Datos crediticios (`infocorp`, `actividad`), `ciclo` y `elegibilidad`. El detalle está en `credito.md` |
| `users` | `email` único | Cuenta de acceso. Activación por `users.active` (boolean) |

**Dueño actual y origen (ADR 0007).** `clientes.asesor_id` y `grupos.asesor_id`
son el asesor **a cargo hoy**; no son nulos y se actualizan al reasignar.
`clientes.creado_por_id` y `grupos.creado_por_id` son el actor del alta, no el
dueño. `asesor_desde` indica desde cuándo rige el asesor actual y
`asesor_asignado_por_id` registra al actor de la última reasignación.

Un pivote `cliente_asesor` o `grupo_asesor` no se usa: hay un asesor a la vez, no
una relación N:M. El historial completo de asignaciones es una tabla de períodos
y se agrega con su propio ADR si BI lo pide.

Asesor y cliente son **especializaciones** de la misma identidad. Hoy el esquema
no impide que una persona sea ambas cosas: si el negocio necesita prohibirlo, es
una regla nueva con su test, no una suposición.

## 2. Estados

**Ciclo de vida (`EstadoRegistro`).** `activo` → opera normalmente. `inactivo` →
retirado; conserva historial y no aparece en selectores nuevos.

La baja es **lógica**: `delete()` escribe `inactivo`; `forceDelete()` y el
borrado masivo lanzan excepción (`DomainModel` / `DomainBuilder`, ya implementado
y con regresión de `truncate`).

**Crédito.** `clientes.elegibilidad` (`apto` / `no_apto`) y `clientes.ciclo`
(entero ≥ 1) son atributos distintos del ciclo de vida:

- `no_apto` **no** retira al cliente: sigue en cartera y sigue pagando; sólo no
  recibe solicitudes nuevas.
- `inactivo` no se usa para negar crédito.
- El ciclo no baja por mal pago. Sólo reinicia a 1 por castigo y reingreso.

Ver `credito.md`.

## 3. Transiciones

| # | Entidad | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | asesor | alta | `activo` | super_admin | persona libre, cuenta con rol `Asesor` |
| 2 | asesor | retiro | `inactivo` | super_admin | sin grupos asignados (activos o inactivos) y sin clientes con préstamos no terminales |
| 3 | asesor | reactivación | `activo` | super_admin | cuenta activa y rol `Asesor` presente |
| 4 | cliente | alta | `activo` | Asesor / JC | asesor asignado obligatorio; `creado_por_id` y `asesor_desde` fijados |
| 5 | cliente | retiro | `inactivo` | Asesor / JC | sin membresía vigente ni préstamo no terminal |
| 6 | cliente | cambio de asesor | `activo` | Asesor / JC | sin membresía con `fecha_salida` nula; mueve los préstamos no terminales del cliente y deja `asesor_desde` / `asesor_asignado_por_id` |
| 7 | cliente | castigo | `no_apto` | sistema / JC / JO | condonación o negociación, o decisión con motivo |
| 8 | cliente | reingreso | `apto`, `ciclo = 1` | sistema / JC / JO | acuerdo pagado y castigo cumplido, o decisión con motivo |
| 9 | grupo | cambio de asesor | `activo` | Asesor / JC | mismo efecto que la fila 6 sobre el grupo y sus integrantes actuales |

**No terminal** = `pendiente`, `observado`, `aprobado`, `firmado`, `activo`. Los
préstamos terminales conservan al asesor que los cerró; se ven desde la ficha del
cliente, no desde el listado del asesor.

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-CAR-1 | Un asesor con grupos asignados (activos o inactivos) no se puede inactivar |
| INV-CAR-2 | Inactivar un asesor no altera sus grupos: primero se reasigna |
| INV-CAR-3 | Un cliente con membresía vigente (aunque el grupo esté inactivo) no cambia de asesor individualmente |
| INV-CAR-4 | Reasignar el grupo completo sí actualiza a sus integrantes actuales |
| INV-CAR-5 | `dni` y `email` son únicos; el alta repetida falla, no duplica |
| INV-CAR-6 | No se retira un cliente con préstamo no terminal o membresía vigente |
| INV-CAR-7 | `no_apto` no altera la cobranza ni la membresía: sólo bloquea solicitudes nuevas |
| INV-CAR-8 | `ciclo ≥ 1` y existe un tramo activo para ese ciclo (INV-CRE-1) |
| INV-CAR-9 | Un asesor con clientes que tienen préstamos no terminales no se inactiva: primero se reasigna la cartera |
| INV-CAR-10 | `clientes.asesor_id` y `grupos.asesor_id` nunca son nulos; un alta sin asesor se rechaza |
| INV-CAR-11 | Reasignar un cliente o grupo mueve `prestamos.asesor_id` de sus préstamos no terminales; `prestamos.asesor_origen_id` no cambia |
| INV-CAR-12 | Un préstamo nuevo, incluido el paralelo, se crea con el `asesor_id` actual del cliente o grupo; otro asesor se rechaza |

## 5. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Ver cartera propia | ✓ | ✓ | ✓ | ✓ |
| Ver cartera ajena | — | ✓ | ✓ | ✓ |
| Alta y edición de cliente | ✓ (su cartera) | ✓ | — | ✓ |
| Alta, edición y retiro de asesor | — | — | — | ✓ |
| Cambio de asesor de cliente | ✓ con regla | ✓ | — | ✓ |

Los scopes `visiblePorUsuario()` fallan cerrado (`whereRaw('1 = 0')`) cuando el
usuario no tiene rol autorizado o no tiene asesor asociado. Una consulta nueva
sin ese scope es un defecto de seguridad, no de estilo.

## 6. Derivado

- **Cartera de un asesor**: sus `grupos` y `clientes` con ese `asesor_id` (dueño
  actual, ADR 0007).
- **Integrantes de un grupo**: `count(grupo_cliente where fecha_salida is null)`;
  nunca una columna.
- No existe contador persistido ni campo `numero_integrantes`.

## 7. Huecos abiertos

- `clientes.ciclo` y `clientes.actividad` son texto libre hoy; si el negocio los
  usa para filtrar, necesitan catálogo o validación de dominio. El ciclo pasa a
  entero con ADR 0004.
- Datos personales (DNI, celular, correo) no se muestran en listados; sólo en
  ficha. Ver `acceso.md`.
- **Historial completo de asignaciones**: hoy se guarda el dueño actual, la fecha
  y el actor de la última reasignación. Si BI pide «quién tuvo este cliente entre
  dos fechas», se agrega una tabla de períodos con su ADR (ADR 0007 §6).
