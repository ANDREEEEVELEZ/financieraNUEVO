# Acceso, autorización y auditoría

- **Tablas:** `users`, `roles`/`permissions` (spatie), tablas de dominio con
  columnas de actor
- **Contexto:** `app/Dominio/Acceso`

## 1. Roles

| Rol | Alcance |
|---|---|
| `super_admin` | Todo. No exime de policy: la policy existe y se evalúa |
| `Asesor` | Su cartera: sus grupos, sus clientes, sus préstamos, sus cobros |
| `Jefe de operaciones` | Desembolso, lectura global, cobros |
| `Jefe de creditos` | Aprobación crediticia, condonaciones, reversión, lectura global |

**No existe `Cajero`.** La cobranza la hace el asesor de la cartera; JO y JC
también pueden registrar pagos; el desembolso lo registra JO.

## 2. Dos niveles, no uno

| Nivel | Pregunta | Mecanismo |
|---|---|---|
| **Capacidad** | ¿Este rol puede ejecutar esta acción sobre este recurso? | Policy de Filament + guard de transición |
| **Alcance de fila** | ¿Esta fila es de su cartera? | Scope `visiblePorUsuario()` + verificación en el servicio |

Un formulario que oculta el botón **no** autoriza. Toda acción se revalida en el
servicio, porque el servicio también se llama desde consola, jobs y tests.

Los scopes de cartera **fallan cerrado**: sin rol autorizado o sin asesor
asociado devuelven vacío (`whereRaw('1 = 0')`). Nunca "todo".

## 3. Actores en los hechos

| Columna | Tabla | Significado |
|---|---|---|
| `registrado_por_id` | `pagos` | Quién registró el cobro |
| `creado_por_id` | `ajuste_deuda`, `movimiento_financiero` | Quién originó el hecho |
| `ejecutado_por_id` | `separaciones_clientes` | Quién ejecutó la separación |
| `subido_por_id` | `documentos` | Quién subió la evidencia |
| `actor_id` | `prestamo_historial` | Quién disparó la transición |

Nunca se reescribe el actor de un hecho ya registrado. Un cambio de responsable
es un hecho nuevo.

## 4. Auditoría

- `prestamo_historial` es **append-only**: no se edita, no se borra, no lleva
  `estado`.
- Toda transición de préstamo escribe una fila con `desde`, `hacia`, `actor_id`,
  `motivo` y fecha.
- No hay `audit_logs` con hash-chain (fuera de alcance de ADR 0001).
- Los cambios de cartera (asesor, membresía) quedan trazados por las columnas de
  actor y por el historial de membresía, no por un log genérico.

## 5. Prohibiciones verificables

| Prohibido | Alternativa |
|---|---|
| `$guarded = []` | `$fillable` explícito |
| `delete()` / `forceDelete()` / `truncate()` sobre dominio | `estado = inactivo` |
| SQL con interpolación | Bindings o query builder |
| `{!! !!}` con datos de usuario | `{{ }}` |
| `request()->all()` a `create()`/`update()` | `FormRequest` o schema de Filament |
| Endpoint de dinero sin rate limit | Limitar login y acciones de cobro/desembolso |
| Upload servido desde `public/` | `storage/app` + controlador con validación de MIME y tamaño |

## 6. Exposición de datos

- DNI, celular y correo **no** se listan en tablas de cartera; sólo en ficha y
  con permiso.
- Un asesor no ve el DNI de clientes de otro asesor.
- Los importes de otros asesores no aparecen en paneles agregados sin rol de
  jefatura.

## 7. Credenciales de primer acceso

- Toda cuenta creada por un tercero nace con contraseña inicial = DNI y la
  bandera `users.must_change_password` (ADR 0012).
- Mientras la bandera esté activa, el panel redirige toda ruta autenticada a
  la página de cambio; el logout queda habilitado. Nadie opera con la
  credencial inicial.
- Restablecer la contraseña desde la edición re-arma la bandera.
- El identificador de acceso es el correo, no el DNI.

## 8. Huecos abiertos

- Matriz fina de permisos por acción todavía no está escrita: hoy existe por
  resource. Se completa junto con cada rebanada, no de una vez.
- No hay política de expiración de sesión ni de doble factor definida.
- No hay registro de accesos denegados; si se necesita auditoría de intentos,
  es una tabla nueva con su ADR.
