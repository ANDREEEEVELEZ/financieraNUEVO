# Producto financiero

- **Tabla:** `producto_financiero`
- **Modelo:** `App\Models\ProductoFinanciero`
- **Enum:** `EstadoRegistro` (`activo` / `inactivo`)
- **Contexto:** `app/Dominio/Credito`
- **ADR:** 0001, 0005, 0009

## 1. Identidad

- `codigo` único: identificador estable del producto (`IND-BASE`, `GRU-BASE`).
- `tipo`: `individual` o `grupal`; determina qué dueño puede usarlo.
- Condiciones comerciales: `tasa_interes`, `periodo_tasa_interes`,
  `tipo_calculo_interes`, `tasa_mora`, `tipo_calculo_mora`, `mora_fija_diaria`,
  `frecuencia_pago`.
- Límites: `monto_min` / `monto_max`, `plazo_min_cuotas` / `plazo_max_cuotas`,
  `integrantes_min` / `integrantes_max`,
  `max_prestamos_activos_por_cliente`.
- Retanqueo: `permite_retanqueo`, `max_cuotas_retanqueo`,
  `permite_retanqueo_en_mora`.
- Vigencia: `vigencia_desde` / `vigencia_hasta`, ambas nullable.
- `estado`: `activo` / `inactivo`.

El préstamo **copia** las condiciones al crearse. Cambiar el producto no mueve
contratos existentes.

## 2. Estados

| Estado | Significado | Dueño |
|---|---|---|
| `activo` | Habilitado para solicitudes nuevas si además está vigente | super_admin |
| `inactivo` | Retirado del catálogo; no se ofrece, pero los préstamos existentes siguen | super_admin |

**Vigente no es un estado guardado.** Se deriva:

```text
vigente = estado = activo
          and (vigencia_desde is null or vigencia_desde <= hoy)
          and (vigencia_hasta is null or hoy <= vigencia_hasta)
```

Un producto `activo` fuera de ventana no se ofrece. Un producto `inactivo` no se
ofrece aunque la fecha esté dentro.

## 3. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | alta | `activo` | super_admin | `codigo` único; rangos coherentes; `periodo_tasa_interes = frecuencia_pago` en v1 |
| 2 | `activo` | edición | `activo` | super_admin | las mismas validaciones; no invalida préstamos existentes |
| 3 | `activo` | inactivar | `inactivo` | super_admin | no hay préstamos nuevos; los existentes siguen |
| 4 | `inactivo` | reactivar | `activo` | super_admin | datos válidos y sin conflicto de `codigo` |

No hay borrado físico. Un producto con préstamos no se elimina nunca.

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-PRO-1 | `monto_min > 0` y `monto_min <= monto_max` |
| INV-PRO-2 | `plazo_min_cuotas >= 1` y `plazo_min_cuotas <= plazo_max_cuotas` |
| INV-PRO-3 | `integrantes_min <= integrantes_max`; en `individual` ambos son nulos |
| INV-PRO-4 | `tasa_interes >= 0` y `tasa_mora >= 0` |
| INV-PRO-5 | `periodo_tasa_interes = frecuencia_pago` en v1 (ADR 0005) |
| INV-PRO-6 | `tipo_calculo_interes = flat` (ADR 0005) |
| INV-PRO-7 | `codigo` único |
| INV-PRO-8 | `vigencia_desde <= vigencia_hasta` cuando ambas existen |
| INV-PRO-9 | `max_cuotas_retanqueo <= plazo_max_cuotas` |
| INV-PRO-10 | Un producto inactivo o fuera de vigencia no habilita solicitudes nuevas |

## 5. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Ver catálogo | ✓ | ✓ | ✓ | ✓ |
| Ver métricas (activos / históricos) | — | ✓ | ✓ | ✓ |
| Crear, editar, activar, inactivar | — | — | — | ✓ |
| Solicitar préstamo con producto preseleccionado | ✓ (su cartera) | — | — | ✓ |

El Asesor ve el catálogo con un botón «Solicitar préstamo» que abre R4.1 o R5.1
con el producto elegido. El botón no crea el préstamo: inicia la solicitud.

## 6. Derivado

| Valor | Cómo |
|---|---|
| Vigente | `estado`, `vigencia_desde`, `vigencia_hasta` y la fecha de hoy |
| Préstamos activos | `count(prestamos where estado = 'activo')` |
| Préstamos históricos | `count(prestamos where estado in terminales)` |
| Monto desembolsado | `sum(monto_final)` de activos e históricos |

No se guardan contadores ni una columna `vigente`.

## 7. Huecos abiertos

- Tasas y plazos comerciales definitivos: los dos productos semilla son de
  prueba (ADR 0009).
- Versionado de condiciones por producto: hoy el préstamo copia y el producto
  cambia para los nuevos.
- No hay columnas de actor en el producto: no se audita quién cambió una tasa.
- Reasignación de producto en un préstamo existente: no se permite; se cancela y
  se crea otro.
