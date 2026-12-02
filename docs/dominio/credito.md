# Crédito — elegibilidad, ciclo y tramos

- **Tablas:** `clientes` (`ciclo`, `elegibilidad`), `tramos_credito`,
  `prestamos` (graduación y origen), `producto_financiero` (retanqueo)
- **Modelos:** `App\Models\Cliente`, `App\Models\TramoCredito`
- **Enums:** `Elegibilidad` (`apto` / `no_apto`), `OrigenPrestamo` (`nuevo` /
  `retanqueo`), `EstadoRegistro` (tramos)
- **Contexto:** `app/Dominio/Credito`
- **ADR:** 0004

## 1. Identidad

Tres atributos responden tres preguntas distintas y no se sustituyen:

| Atributo | Valores | Pregunta |
|---|---|---|
| `clientes.estado` | `activo` / `inactivo` | ¿Está en la cartera? |
| `clientes.elegibilidad` | `apto` / `no_apto` | ¿Puede recibir crédito nuevo? |
| `clientes.ciclo` | entero ≥ 1 | ¿Cuánto puede recibir? |

`tramos_credito` es el catálogo: `ciclo` único, rango de monto, umbrales de
graduación y, opcionalmente, rango de plazo. Es dato, no código. Si
`plazo_min_cuotas` y `plazo_max_cuotas` son nulos, el plazo sale del producto.

Semilla vigente (`config/credito.php` es la fuente; en ejecución manda la tabla):

| Ciclo | Mínimo | Máximo |
|---|---|---|
| 1 | 400,00 | 400,00 |
| 2 | 400,00 | 500,00 |
| 3 | 400,00 | 700,00 |
| 4 | 400,00 | 900,00 |
| 5 | 400,00 | 1 000,00 |

El combo de la solicitud avanza de `paso_monto` (100) en 100 desde el mínimo.
Todos los ciclos comparten el mínimo de S/ 400; lo que crece es el techo.

`prestamos.origen` (`nuevo` / `retanqueo`) más `prestamo_origen_id` identifican
una consolidación. `prestamo_origen_id` es único: un préstamo se consolida una
sola vez.

## 2. Estados

### Elegibilidad

| Estado | Significado | Efecto |
|---|---|---|
| `apto` | Puede solicitar crédito | Nada especial |
| `no_apto` | No recibe crédito nuevo | Sigue en cartera, sigue pagando; sólo se bloquean solicitudes |

`no_apto` **no** es un estado del ciclo de vida: no saca al cliente del grupo ni
de la cobranza.

### Tramo

`activo` / `inactivo` (`EstadoRegistro`). Un tramo inactivo no se ofrece y no
habilita graduación hacia él.

## 3. Transiciones

| # | Entidad | Disparador | Hacia | Actor | Guarda |
|---|---|---|---|---|---|
| 1 | cliente | cierre con condonación o negociación | `no_apto` | sistema | ajuste de deuda o mora terminal registrado |
| 2 | cliente | acuerdo pagado completo | `no_apto` con `castigo_hasta` | sistema | saldo del acuerdo en cero |
| 3 | cliente | castigo cumplido | `apto`, `ciclo = 1` | sistema (job diario) | `castigo_hasta <= hoy` |
| 4 | cliente | decisión manual | `no_apto` | JC / JO | motivo obligatorio |
| 5 | cliente | decisión manual | `apto`, `ciclo = 1` | JC / JO | motivo obligatorio |
| 6 | cliente | cierre de préstamo | `ciclo + 1` | sistema | G1–G4 verdaderas y tramo siguiente activo |
| 7 | cliente | cierre de préstamo | mismo `ciclo` | sistema | al menos una de G1–G4 falsa |
| 8 | préstamo | solicitud | `pendiente` con `origen = retanqueo` | Asesor | guards de retanqueo |
| 9 | tramo | alta o edición | `activo` / `inactivo` | super_admin | `monto_max ≥ monto_min > 0`; plazos coherentes |

El ciclo **nunca baja por mal pago**. Sólo se reinicia a 1 por castigo y
reingreso (transiciones 3 y 5).

## 4. Graduación

Se evalúa una sola vez, al cerrar el préstamo, contra el tramo del ciclo vigente:

| Regla | Pregunta | Parámetro |
|---|---|---|
| `G1 pago_integro` | ¿Cerró sin condonar ni negociar? | `requiere_pago_integro` |
| `G2 atraso_por_cuota` | ¿Ninguna cuota superó el atraso máximo? | `max_atraso_cuota_dias` |
| `G3 atraso_total` | ¿La suma de atrasos no superó el tope? | `max_atraso_total_dias` |
| `G4 sin_mora_abierta` | ¿No quedó mora abierta? | siempre |

Las cuatro verdaderas → `ciclo + 1`. Una falsa → mismo ciclo. El préstamo guarda
`ciclo_evaluado`, `graduo` y `evaluado_en`; si `evaluado_en` existe, no se
reevalúa.

## 5. Retanqueo

Préstamo nuevo que consolida las últimas N cuotas de uno anterior.

| Guard | Regla |
|---|---|
| Producto | `permite_retanqueo = true` |
| Origen | `activo`, mismo `tipo`, mismo dueño |
| Cuotas previas | todas `pagada` salvo las últimas N |
| N | `1 ≤ N ≤ min(max_cuotas_retanqueo, cuotas del origen)` |
| Mora | origen sin mora abierta, salvo `permite_retanqueo_en_mora` |
| Monto | `monto_solicitado ≥ saldo_consolidado` y neto > 0 |
| Cliente | `apto` y dentro de su tramo |
| Unicidad | `prestamo_origen_id` único |

El desembolso genera cuotas nuevas sobre `monto_final`, registra un `pago` de
consolidación en el origen y dos movimientos de caja espejo (egreso completo,
ingreso consolidado). El efectivo neto es la diferencia. La mora no se consolida.

## 6. Invariantes

| ID | Regla |
|---|---|
| INV-CRE-1 | `ciclo ≥ 1` y existe un tramo `activo` para ese ciclo |
| INV-CRE-2 | Un préstamo nuevo no supera el tramo del cliente; en grupal, cada participación respeta el tramo de su integrante |
| INV-CRE-3 | `no_apto` no impide cobrar ni permanecer en el grupo; sólo bloquea solicitudes nuevas |
| INV-CRE-4 | No se retira un cliente con préstamo no terminal o membresía vigente |
| INV-CRE-5 | La graduación se evalúa una sola vez por préstamo y sólo al cierre |
| INV-CRE-6 | Sin las cuatro reglas verdaderas el ciclo no sube; nunca baja por mal pago |
| INV-CRE-7 | El ciclo sólo reinicia a 1 por castigo y reingreso |
| INV-CRE-8 | `no_apto` por condonación o negociación no se revierte sin acuerdo pagado o decisión de JC/JO con motivo |
| INV-CRE-9 | El retanqueo exige origen `activo`, mismo tipo y dueño, cuotas finales contiguas y origen no consolidado antes |
| INV-CRE-10 | La mora no se consolida en el retanqueo |
| INV-CRE-11 | El neto del retanqueo es estrictamente positivo |
| INV-CRE-12 | Reabrir un préstamo por reversión no baja el ciclo si el cliente ya tiene un préstamo posterior desembolsado; el caso se escala a JC |

## 7. Quién puede qué

| Acción | Asesor | JC | JO | super_admin |
|---|---|---|---|---|
| Solicitar préstamo o retanqueo | ✓ (su cartera) | ✓ | — | ✓ |
| Aprobar monto y N del retanqueo | — | ✓ | — | ✓ |
| Desembolsar | — | — | ✓ | ✓ |
| Marcar `no_apto` / `apto` con motivo | — | ✓ | ✓ | ✓ |
| Administrar tramos | — | — | — | ✓ |

## 8. Derivado

| Valor | Cómo |
|---|---|
| Tramo vigente | `tramos_credito` activo con `ciclo = clientes.ciclo` |
| Préstamo consolidado | `prestamo_origen_id` no nulo |
| Neto del retanqueo | `monto_final − saldo_consolidado` |
| Graduación | Reglas G1–G4 sobre `cuota_individual`, `moras` y `ajuste_deuda` |

## 9. Huecos abiertos

- Scoring automático: hoy `elegibilidad` es manual y el ciclo se gana por pago.
- Separación de moroso y rescate de buenos pagadores (E10): la deuda vive en
  `participaciones`/`cuota_individual`, así que retirar a un integrante no mueve
  su deuda. Falta decidir qué pasa con la responsabilidad grupal.
- El castigo se mide en meses calendario; no se definió si corre desde el pago
  del acuerdo o desde la condonación. Se toma desde el pago del acuerdo.
- **Montos de los ciclos 2..5**: definidos en `config/credito.php` y sembrados en
  `tramos_credito` (tabla §1). Si un tramo siguiente no existe o está inactivo,
  la graduación no tiene destino y el cliente se queda en su ciclo. Cambiar un
  monto es un registro, no un despliegue; el plazo sigue saliendo del producto
  salvo que el tramo lo sobrescriba.
- **Doble graduación**: la evaluación es por préstamo. Un cliente con dos
  préstamos activos de productos distintos puede cerrar ambos y subir dos ciclos.
  Si se quiere una graduación por período, se agrega una ventana al tramo.
