# Membresía — grupo_cliente

- **Tabla:** `grupo_cliente`
- **Modelo:** `App\Models\GrupoCliente`
- **Enum:** `EstadoRegistro` (`activo` / `inactivo`)
- **Contexto:** `app/Dominio/Grupos`
- **Servicio:** `App\Services\GrupoMembershipService` (migra a `App\Aplicacion\Grupos`)

## 1. Identidad

- Una fila por **período de pertenencia**, no por par (grupo, cliente).
- `fecha_ingreso` obligatoria; `fecha_salida` nula mientras está vigente.
- `rol`: `lider` o `miembro` (canónico). El valor legado `Líder Grupal` se tolera
  en lectura, no se escribe.
- "Actual" y "anterior" **no son estados**: se derivan de `fecha_salida is null`.

## 2. Estados

| Estado | Significado |
|---|---|
| `activo` | Pertenencia vigente (`fecha_salida` nula) |
| `inactivo` | Cerrada (`fecha_salida` con fecha) |

Invariante de coherencia: `estado = activo` ⇔ `fecha_salida is null`. Escribir
una sin la otra es un defecto.

## 3. Transiciones

| # | Desde | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | — | alta | `activo` | Asesor / JC | cliente sin grupo activo; grupo activo; sin préstamo no terminal |
| 2 | `activo` | baja | `inactivo` | Asesor / JC | `fecha_salida` ≥ `fecha_ingreso`; no es el líder si quedan integrantes; sin préstamo no terminal (ver excepción de morosidad, §7) |
| 3 | `activo` | transferencia | `inactivo` + alta nueva en destino | Asesor / JC | autorización sobre origen y destino; destino activo |
| 4 | `inactivo` | reingreso | (fila nueva `activo`) | Asesor / JC | se crea período nuevo; la fila cerrada nunca se reabre |

## 4. Invariantes

| ID | Regla |
|---|---|
| INV-MEM-1 | Un cliente no tiene dos membresías vigentes a la vez, ni en el mismo grupo ni en otro |
| INV-MEM-2 | `fecha_salida` nunca es anterior a `fecha_ingreso` |
| INV-MEM-3 | `estado = inactivo` ⇔ `fecha_salida` no nula |
| INV-MEM-4 | No se remueve ni transfiere al líder mientras queden otros integrantes |
| INV-MEM-5 | Todo cambio de membresía corre en una transacción; si falla una baja posterior del lote, se revierten todas |
| INV-MEM-6 | Las membresías no se borran: nunca `delete()` ni `detach()` |
| INV-MEM-7 | No hay cambios con préstamo no terminal (`pendiente`, `observado`, `aprobado`, `firmado`, `activo`) |
| INV-MEM-8 | El reingreso crea una fila nueva; el historial previo queda intacto |

## 5. Quién puede qué

Asesor sobre grupos de su cartera; JC sobre todos; JO sólo lectura. La
autorización de transferencia se evalúa **por grupo**: origen y destino.

## 6. Derivado

- Integrantes actuales / ex integrantes.
- Número de integrantes del grupo.
- La pertenencia a un grupo activo del cliente.

## 7. Huecos abiertos

- **Concurrencia (bloqueante para el commit pendiente)**: `check` + `insert` sin
  bloqueo permite dos altas simultáneas del mismo cliente. Requiere
  `lockForUpdate` por cliente/grupo y, idealmente, unicidad parcial a nivel de
  motor. Sin eso, INV-MEM-1 no está garantizada.
- INV-MEM-1 no tiene restricción en base de datos; hoy es sólo servicio.
- **Separación de un moroso (E10, diferido)**: INV-MEM-7 bloquea cambios de
  integrantes mientras el préstamo grupal no termina, pero un integrante que no
  paga impide que el préstamo termine. Hay un bloqueo mutuo. La deuda **sigue al
  cliente** (`cuota_individual → participacion → cliente`), así que sacarlo del
  grupo no mueve su saldo; falta decidir qué pasa con la responsabilidad grupal y
  si la mora se divide entre los que quedan. No se implementa hasta cerrar E10.
