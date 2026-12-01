# ADR 0009 — Productos financieros: catálogo, vigencia y administración

- **Estado:** aceptado
- **Fecha:** 2026-11-28
- **Enmienda:** ADR 0001 (estado del producto y seeders). Los parámetros del
  producto viven en `docs/esquema.md` §4.
- **Ámbito:** administración y lectura de `producto_financiero`. No cambia el
  cálculo de interés (ADR 0005) ni la mora (ADR 0003).

## Decisión en una línea

El producto es un **catálogo administrable**: `estado` es el ciclo de vida
(`activo` / `inactivo`), «vigente» se **deriva** de la ventana de vigencia, y los
roles ven cosas distintas: `super_admin` administra, JC/JO leen métricas y el
Asesor lee con un botón para solicitar.

## 1. Contexto

`producto_financiero` existe en el DER y en el esquema, pero no tiene pantalla ni
reglas de administración. El esquema anterior definió `estado = vigente`, lo que
mezcla dos cosas: si el producto está habilitado y si su ventana de campaña está
abierta. El README de dominio lo dejó como hueco declarado.

R4.1 asume «producto vigente». Sin una rebanada de administración, no hay forma
de crear el producto que la solicitud necesita.

## 2. Decisiones

### 2.1 Dos conceptos separados

| Concepto | Dónde vive | Significado |
|---|---|---|
| Habilitado | `producto_financiero.estado` | `activo` / `inactivo`; lo controla `super_admin` |
| Vigente | derivado | `vigencia_desde <= hoy <= vigencia_hasta` (extremos nulos = abiertos) |

Un producto `activo` pero fuera de vigencia **no** se ofrece para solicitudes
nuevas; los préstamos existentes siguen su contrato. Un producto `inactivo` no se
ofrece aunque la fecha esté dentro de la ventana.

No se guarda `vigente` ni `vencido`: se calcula. Guardarlo obliga a un job que lo
actualice y crea una segunda verdad.

### 2.2 Administración por rol

| Rol | Productos | Métricas |
|---|---|---|
| `super_admin` | CRUD completo (alta, edición, activar, inactivar) | Sí |
| `Jefe de creditos` | Sólo lectura | Préstamos activos e históricos por producto |
| `Jefe de operaciones` | Sólo lectura | Préstamos activos e históricos por producto |
| `Asesor` | Sólo lectura | Botón «Solicitar préstamo» con el producto preseleccionado |

No hay borrado físico: inactivar es el retiro. Un producto con préstamos no se
borra nunca.

### 2.3 Métricas derivadas

Se calculan desde `prestamos`, nunca se guardan:

- **Préstamos activos:** `count(prestamos where estado = 'activo')`.
- **Préstamos históricos:** `count(prestamos where estado in terminales)`.
- **Monto desembolsado:** `sum(monto_final)` de los préstamos activos e
  históricos.

Una sola consulta agregada por producto; prohibido una consulta por fila.

### 2.4 Dos productos semilla para pruebas

El seeder crea dos productos base, marcados como datos de prueba:

| Código | Tipo | Uso |
|---|---|---|
| `IND-BASE` | individual | Solicitud individual |
| `GRU-BASE` | grupal | Solicitud grupal |

Valores de prueba: tasa `3.500` en puntos porcentuales, período y frecuencia
`semanal`, método `flat`, monto entre 400 y 1 000, plazo 4–12 cuotas, integrantes
3–10 en el grupal. No son tasas comerciales definitivas: son la base para
`migrate:fresh --seed` y para los tests.

`super_admin` puede crear otros y modificar estos.

### 2.5 Reglas de validación

- `monto_min <= monto_max`, ambos > 0.
- `plazo_min_cuotas <= plazo_max_cuotas`, ambos >= 1.
- `integrantes_min <= integrantes_max`; en individual, ambos nulos.
- `tasa_interes >= 0`, `tasa_mora >= 0`.
- `periodo_tasa_interes = frecuencia_pago` en v1 (ADR 0005).
- `tipo_calculo_interes = flat` (ADR 0005).
- `vigencia_desde <= vigencia_hasta` cuando ambas existen.
- `codigo` único.
- `max_cuotas_retanqueo <= plazo_max_cuotas`.

## 3. Cambios de esquema

| Tabla | Cambio |
|---|---|
| `producto_financiero` | `estado` pasa a `activo` / `inactivo` (default `activo`); se elimina `vigente` como valor guardado |
| `producto_financiero` | sin columnas nuevas; `periodo_tasa_interes` y `tipo_calculo_interes` ya vienen de ADR 0005 |

Se edita la migración original. No hay migración de parche.

## 4. Consecuencias

- El catálogo se administra sin tocar código; agregar un producto es un registro.
- «Vigente» no puede quedar desactualizado: se calcula en la consulta.
- Las métricas son siempre coherentes con los préstamos, a costo de una consulta
  agregada.
- R4.0 desbloquea R4.1 y R5.1.
- El seed deja dos productos usables apenas termina `migrate:fresh --seed`.

## 5. Fuera de alcance

- Versionado de condiciones por producto (el préstamo ya copia las suyas).
- Campañas con reglas propias (siguen siendo una vigencia).
- Comisiones por producto.
- Historial de cambios del producto.

## 6. Huecos abiertos

- Tasas y plazos comerciales definitivos: los semilla son de prueba.
- ¿Un producto inactivo puede reactivarse? Se decide que sí, si sus datos siguen
  siendo válidos; no hay regla de terminalidad como en el grupo.
- ¿Se audita quién cambió una tasa? Hoy no hay columnas de actor en el producto.
