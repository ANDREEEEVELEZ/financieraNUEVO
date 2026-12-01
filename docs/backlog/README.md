# Backlog por dominio

`docs/product-backlog.md` es el **roadmap**: épicas, orden y dependencias. Este
directorio es el **tablero de trabajo**, un archivo por dominio.

## Formato del tablero

| Columna | Qué contiene |
|---|---|
| `ID` | El de `docs/product-backlog.md` |
| `Rebanada` | El nombre, no el criterio: el criterio vive en el PRD |
| `Estado` | `por_hacer`, `en_curso`, `terminado` |
| `Depende de` | IDs o hitos que deben estar cerrados antes de abrirla |
| `PRD §` | La sección que define la aceptación |
| `Task` | El pack de contexto en `odd/tasks/` |
| `Commit` | El hash que cerró la rebanada; es la prueba de estado |

Sin notas ni prosa: lo que no entra en una celda va al PRD o al task file.

## Estados

| Valor | Significado |
|---|---|
| `por_hacer` | Definida o pendiente de DoR; nadie la está trabajando |
| `en_curso` | Una sesión la tomó; el dominio queda bloqueado para otra |
| `terminado` | DoD completo, en el commit del trabajo |

## Reglas

- **Un solo `en_curso` por dominio.** Es el lock: dos sesiones en el mismo
  dominio se pisan.
- El estado y el `Commit` se actualizan en el **mismo commit** que el trabajo.
- `terminado` exige DoD completo; no alcanza con que compile.
- El DoR y el DoD están en `AGENTS.md`; no se repiten acá.
- Un dominio distinto puede avanzar en paralelo.

## Tableros

| Dominio | Archivo |
|---|---|
| Cartera | `cartera.md` |
| Producto financiero | se crea al abrir R4.0 |
| Grupos | se crea al abrir R3.1 |
| Crédito | se crea al abrir R11.1 |
| Préstamos | se crea al abrir R4.1 |
| Cuotas | se crea al abrir R4.4 |
| Cobranza | se crea al abrir R6.1 |
| Mora | se crea al abrir R7.1 |
| Acceso | se crea al abrir R9.1 |
| Reportes | se crea al abrir R8.1 |
