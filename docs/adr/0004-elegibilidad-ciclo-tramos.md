# ADR 0004 — Elegibilidad, ciclo y tramos de crédito

- **Estado:** aceptado
- **Fecha:** 2026-11-26
- **Enmienda:** ADR 0001 (DER y parámetros del producto), que difería el
  catálogo de tramos. El esquema vigente está en `docs/esquema.md`.
- **Dividido:** el 2026-11-29. La graduación y el castigo pasan a ADR 0010; el
  retanqueo, a ADR 0011.

## Decisión

Tres atributos responden tres preguntas distintas y ninguno reemplaza a otro:
`clientes.estado` dice si está en la cartera, `clientes.elegibilidad` dice si
puede recibir crédito nuevo y `clientes.ciclo` dice cuánto. El ciclo es un tramo
de un catálogo (`tramos_credito`), no un número suelto en la fila del cliente.

| Atributo | Valores | Pregunta |
|---|---|---|
| `estado` | `activo` / `inactivo` | ¿Está en la cartera? |
| `elegibilidad` | `apto` / `no_apto` | ¿Puede recibir crédito nuevo? |
| `ciclo` | entero ≥ 1 | ¿Cuánto puede recibir? |

## Porqué

- `clientes.estado` hacía dos trabajos: retirar de cartera y bloquear crédito.
  Marcar `inactivo` a un cliente con préstamo activo lo saca del panel del asesor
  y se deja de cobrar. Ese es el defecto que se corrige.
- `ciclo` era `string(50)` libre: sin monto asociado, sin condición de subida y
  sin historial.
- El negocio arranca en ciclo 1 con S/ 400 y sube al terminar un préstamo, pero
  la regla no existía escrita.
- Los umbrales cambian por campaña; si viven en código, cada cambio es un
  despliegue.

## Decisión en detalle

### `no_apto` no saca de la cartera

- `inactivo` **saca** al cliente de la cartera y de la cobranza. No se usa para
  negar crédito.
- `no_apto` **no saca** al cliente: sigue en su grupo, sigue pagando y sigue
  apareciendo en la cobranza. Sólo bloquea solicitudes nuevas.
- Un cliente `apto` en ciclo 1 sigue siendo apto.

`clientes.estado = inactivo` exige que el cliente no tenga préstamo en
`pendiente`, `observado`, `aprobado`, `firmado` o `activo`, ni membresía vigente.
Es la misma guarda que ya aplica a asesores y grupos.

### El tramo es un catálogo

| Columna | Tipo | Regla |
|---|---|---|
| `ciclo` | tinyint unsigned | único, ≥ 1 |
| `monto_min` / `monto_max` | decimal(12,2) | `monto_max ≥ monto_min > 0` |
| `plazo_min_cuotas` / `plazo_max_cuotas` | smallint unsigned, nullable | ambos nulos = hereda el rango del producto; si vienen, `plazo_max ≥ plazo_min ≥ 1` |
| `max_atraso_cuota_dias` | smallint unsigned | requisito de egreso (ADR 0010) |
| `max_atraso_total_dias` | smallint unsigned | requisito de egreso (ADR 0010) |
| `requiere_pago_integro` | boolean | requisito de egreso (ADR 0010) |
| `estado` | string(20) | `activo` / `inactivo` |

Semilla vigente (`config/credito.php`):

| Ciclo | Mínimo | Máximo |
|---|---|---|
| 1 | 400,00 | 400,00 |
| 2 | 400,00 | 500,00 |
| 3 | 400,00 | 700,00 |
| 4 | 400,00 | 900,00 |
| 5 | 400,00 | 1 000,00 |

El combo de la solicitud avanza de 100 en 100 desde el mínimo (`paso_monto`).
Todos los ciclos comparten el mínimo de S/ 400: lo que crece es el techo.

**Alcance:** el tramo es por persona. En un préstamo individual se aplica al
titular; en uno grupal, a la participación de cada integrante. La suma de
participaciones es el monto del préstamo, pero el límite se valida por persona.

`clientes.ciclo` no lleva FK a `tramos_credito`: el tramo se valida en el
servicio contra el tramo `activo` del ciclo. Una FK sobre una columna única no
expresa «el tramo vigente» sin acoplar el catálogo a cada fila.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| Un valor `bloqueado` en `clientes.estado` | vuelve a mezclar cartera con crédito: el cliente desaparece de la cobranza |
| `ciclo` como número suelto con montos en código | cada campaña exige un despliegue y no queda historial de umbrales |
| FK de `clientes.ciclo` a `tramos_credito` | no puede exigir que el tramo esté `activo` ni desacoplar el catálogo de la fila |
| Validar el tramo sobre el monto total del préstamo grupal | el límite es de cada persona, no del grupo |

## Consecuencias

- Se puede negar crédito sin perder la cobranza.
- Cambiar umbrales o montos es un registro, no un despliegue.
- El catálogo `tramos_credito` es la 19.ª tabla de dominio.

## Esquema

`clientes`: `ciclo` pasa a `unsignedTinyInteger` default 1 con check ≥ 1;
`elegibilidad` string(20) default `apto` con check; `motivo_no_apto`
string(255) nullable; `castigo_hasta` date nullable; `elegibilidad_por_id` FK
`users` nullable `restrict`; `elegibilidad_en` timestamp nullable; índice en
`elegibilidad`. Tabla nueva `tramos_credito`. `config/credito.php` siembra
`tramos` y `paso_monto`.

## Huecos

- Scoring automático: hoy `elegibilidad` es manual y el ciclo se gana por pago.
  El scoring reemplaza las reglas de ADR 0010 cuando exista.
