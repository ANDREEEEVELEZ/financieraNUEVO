# ADR 0002 — Monolito modular con core de dominio aislado

- **Estado:** aceptado
- **Fecha:** 2026-11-18
- **Ámbito:** estructura de la aplicación. No cambia el esquema de ADR 0001.
- **Relación:** complementa ADR 0001 (modelo de datos y ciclo de vida del préstamo).

## Decisión en una línea

Un monolito Laravel en tres zonas —`Dominio`, `Aplicacion`, adaptadores— con una
sola regla verificable: **`app/Dominio` no conoce a Laravel**.

## 1. Contexto

La migración al esquema aprobado en ADR 0001 atravesó modelos, controladores,
rutas, middleware, vistas y pruebas al mismo tiempo. La integración avanzó por
**capas** (esquema, identidad, cartera, finanzas, cobranza, UI) y cada capa
necesitaba a las demás para funcionar: los prefijos no eran ejecutables solos,
el candidato crecía y la revisión no convergía.

El diagnóstico no es de framework ni de base de datos: es de **ubicación de la
regla de negocio**. Hoy vive repartida entre modelos Eloquent, páginas Filament,
servicios y migraciones, así que cualquier defecto de dominio sólo aparece al
ejecutar una pantalla contra una base real.

## 2. Decisión

### 2.1 Tres zonas, una dirección de dependencia

```text
app/Dominio/<Contexto>/        PHP puro. Enums, objetos de valor, transiciones,
                               invariantes, excepciones de dominio.
app/Aplicacion/<Contexto>/     Servicios transaccionales. Orquestan modelos,
                               aplican el dominio, escriben y emiten eventos.
app/Models/                    Eloquent delgado: relaciones, casts, scopes.
app/Filament/ , app/Http/      Adaptadores de entrada.
```

Regla única y verificable:

```text
Dominio      -> nada (ni Illuminate, ni Models, ni Http)
Aplicacion   -> Dominio + Models + DB
Adaptadores  -> Aplicacion + Models
```

Se comprueba con una búsqueda simple (`DOMAIN_IMPORTS` en la revisión):
`grep -rn "use Illuminate" app/Dominio` debe devolver cero.

### 2.2 Contextos

| Contexto | Alcance |
|---|---|
| `Cartera` | persona, asesor, cliente, cartera del asesor |
| `Grupos` | grupo, membresía, liderazgo, transferencias |
| `Prestamos` | solicitud, revisión, firma, desembolso, participaciones |
| `Cuotas` | cuota individual, proyección de cuota grupal |
| `Cobranza` | pago, distribución, caja, reversión |
| `Mora` | devengo, vencimiento, recuperación |
| `Credito` | elegibilidad, ciclo, tramos y retanqueo |
| `Acceso` | roles, autorización, actores, auditoría |

### 2.3 Objetos de valor mínimos

Sólo donde el tipo evita un error real:

- `Dinero` — importe en **céntimos enteros** (`int`), nunca `float` ni aritmética
  sobre strings. La base guarda `DECIMAL(12,2)` y el cast `decimal:2` devuelve
  string; el borde convierte a céntimos y toda suma, resta y reparto ocurre en
  enteros. El reparto de un monto en N cuotas usa cociente y resto, de modo que
  la última absorbe la diferencia.
- Estados: los enums existentes de `app/Enums`, sin duplicarlos.
- Identificadores de actor: enteros tipados en la firma del servicio.

Nada más. Un objeto de valor que envuelve un `string` sin regla propia es ruido.

Regla de borde: **un solo tipo interno para calcular**. El string decimal vive
en la base, la configuración, el JSON y la UI; nunca en una operación.

### 2.4 Transiciones

Una transición es un objeto o método del dominio que **valida y rechaza**:
disparador, estado de origen, estado de destino, actor autorizado y guardas.
Si no se cumple, lanza una excepción de dominio; no se ignora ni se devuelve
`false` en silencio.

El modelo Eloquent **no** contiene la máquina de estados. Contiene el cast del
enum y las relaciones.

### 2.5 Invariantes

Cada invariante de `docs/dominio/*` es un test con nombre propio y se ejecuta
**sin base de datos** cuando la regla es de dominio puro. Las que dependen de
filas (saldos, pertenencia, unicidad) se prueban en la capa de aplicación con
`RefreshDatabase`.

## 3. Lo que esta decisión rechaza

| Rechazado | Motivo |
|---|---|
| Microservicios | Se necesita atomicidad de dinero y un solo despliegue. La partición de datos no está justificada. |
| Hexagonal con puertos e interfaces | Un solo ORM y un solo transporte. Las interfaces no se sustituyen nunca; sólo agregan indirección. |
| Patrón repositorio | Eloquent ya es el repositorio. Envolverlo duplica consultas y esconde el `lockForUpdate`. |
| Capa DTO | Los formularios de Filament y los `FormRequest` ya son el límite de entrada. |
| Reescritura en Rust/Go | Se evaluó: no hay problema de rendimiento medido y se perdería autorización, panel, migraciones, colas y 218 pruebas. Un servicio acotado de cálculo puede justificarse más adelante, no el dominio. |
| Reescritura desde cero | El esquema, el ADR 0001 y las pruebas codifican conocimiento de dominio que no se reconstruye gratis. |

Ninguna de estas exclusiones impide un monolito modular sano.

## 4. Consecuencias

**Positivas**

- Las reglas de dinero se prueban en milisegundos y sin Docker.
- Un defecto de dominio aparece en un test barato, no en la quinta ronda de revisión de un candidato de 20 000 líneas.
- La revisión de un cambio se acota a la zona que toca.

**Costos asumidos**

- `app/Services` migra a `app/Aplicacion/<Contexto>` **rebanada por rebanada**, sin reescritura masiva y sin mover archivos que la rebanada no toca.
- Duplicación temporal: mientras un servicio migra, conviven la ruta vieja y la nueva. Cada migración es un work-unit commit.
- La regla de dependencia necesita vigilancia: sin la comprobación en revisión, `app/Dominio` se contamina en dos semanas.

## 5. Fuera de alcance

- Cambios de esquema. El esquema es `docs/esquema.md`.
- Reorganización de `app/Filament` por contexto. Los recursos siguen donde están.
- Servicios externos, mensajería, CQRS, eventos de dominio persistentes.
- Reescritura del panel de administración.
