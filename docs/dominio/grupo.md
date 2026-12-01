# Grupo

- **Tabla:** `grupos`
- **Modelo:** `App\Models\Grupo`
- **Enum:** `EstadoRegistro` (`activo` / `inactivo`). "Retirado" es el nombre de
  negocio de `inactivo`.
- **Contexto:** `app/Dominio/Grupos`

## 1. Identidad

- `asesor_id` obligatorio: todo grupo pertenece a una cartera.
- `nombre`, `fecha_registro`, `calificacion` (texto, informativo).
- No guarda integrantes ni número de integrantes.
- Préstamos: `prestamos.grupo_id`. Un grupo puede tener varios préstamos a lo
  largo del tiempo, pero sólo uno no terminal a la vez.

## 2. Estados

| Estado | Qué significa | Dueño |
|---|---|---|
| `activo` | Opera: recibe préstamos y cambios de integrantes | Asesor |
| `inactivo` | Retirado y **terminal**: historial visible, sin operaciones nuevas ni reactivación | Asesor / JC |

## 3. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | crear | `activo` | Asesor / JC | un líder entre los integrantes; asesor asignado; si la creación se origina en una solicitud, integrantes dentro del rango del producto |
| 2 | `activo` | retirar | `inactivo` | Asesor / JC | sin préstamos no terminales; se cierran las membresías |
| 3 | `activo` | cambio de asesor | `activo` | Asesor / JC | el asesor destino debe existir y estar activo |

**El retiro es terminal.** No existe transición `inactivo → activo`: un grupo
retirado no se reactiva. Si los integrantes vuelven, se crea un **grupo nuevo**
con historial, deuda y membresías propias. La continuidad crediticia vive en el
cliente (`clientes.ciclo`, `clientes.elegibilidad`), no en el grupo.

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-GRU-1 | Un grupo activo tiene al menos un integrante actual |
| INV-GRU-2 | Un grupo tiene exactamente un líder entre sus integrantes actuales |
| INV-GRU-3 | Un grupo activo no puede quedar sin integrantes por una baja: se inactiva |
| INV-GRU-4 | No se modifican integrantes si existe un préstamo en `pendiente`, `observado`, `aprobado`, `firmado` o `activo` |
| INV-GRU-5 | Retirar un grupo cierra las membresías con `fecha_salida`; no borra filas |
| INV-GRU-6 | Un grupo retirado no se reactiva: volver exige un grupo nuevo |
| INV-GRU-7 | Un grupo inactivo no recibe préstamos nuevos |

## 5. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Crear grupo | ✓ (su cartera) | ✓ | — | ✓ |
| Editar nombre / asesor | ✓ (su cartera) | ✓ | — | ✓ |
| Retirar | ✓ (su cartera) | ✓ | — | ✓ |
| Transferir integrantes | ✓ (origen y destino autorizados) | ✓ | — | ✓ |

La autorización de transferencia exige permiso **sobre origen y destino**. Un
destino no autorizado es rechazo, no error de servidor.

## 6. Derivado

| Valor | Cómo |
|---|---|
| Número de integrantes | `count(grupo_cliente)` con `fecha_salida` nula |
| Integrantes actuales | `Grupo::clientes()` |
| Ex integrantes | `Grupo::exIntegrantes()` |
| Calificación | Dato informativo; si pasa a calcularse, sale de la cobranza, no de esta tabla |

## 7. Huecos abiertos

- **Retiro con deuda**: retirar un grupo cuyas cuotas siguen impagas no cancela
  la deuda. La cobranza posterior al retiro define en E10; hoy el retiro ya exige
  que no haya préstamo no terminal.
- `calificacion`: ¿texto manual o derivada de mora? Hoy es manual.
- No existe estado intermedio (`suspendido`). No se agrega sin una regla que lo
  distinga de `inactivo`.
