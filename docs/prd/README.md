# PRD por dominio

Un PRD responde **qué construimos, para quién y cómo se acepta**. No repite las
reglas del negocio: enlaza a `docs/dominio/` y a `docs/adr/`.

## Dominios

| Dominio | PRD | Backlog | Estado |
|---|---|---|---|
| Cartera | `cartera.md` | `../backlog/cartera.md` | listo |
| Grupos | `grupos.md` | se crea con R3.1 | borrador |
| Crédito | `credito.md` | se crea con R11.1 | borrador |
| Producto financiero | `producto.md` | se crea con R4.0 | borrador |
| Préstamos | `prestamos.md` | se crea con R4.1 | borrador |
| Cuotas | `cuotas.md` | se crea con R4.4 | borrador |
| Cobranza | `cobranza.md` | se crea con R6.1 | borrador |
| Mora | `mora.md` | se crea con R7.1 | borrador |
| Acceso | `acceso.md` | se crea con R9.1 | borrador |
| Reportes | `reportes.md` | se crea con R8.1 | borrador |

Estados del PRD, con una sola fuente: esta tabla.

| Estado | Significado |
|---|---|
| `borrador` | Escrito para tomar requisitos. Ninguna rebanada lo implementó todavía; puede cambiar sin ceremonia |
| `listo` | Una rebanada pasó el DoR con este PRD; se mantiene sincronizado con el código |
| `terminado` | Todas sus rebanadas cerraron; queda como referencia |

Un PRD `borrador` **no se lee por curiosidad**: se abre cuando su dominio entra
en DoR. Ahí se endurecen los criterios de aceptación y los `INV-*` que la
rebanada cubre.

`Caja` no tiene PRD propio: pertenece al contexto `Cobranza` y se especifica en
`cobranza.md` (mapa de contextos de `../dominio/README.md`).

**E0 / R0.1** (vocabulario de estados) no tiene PRD: es una decisión transversal
sin pantalla. Se resuelve en `docs/dominio/README.md` y, si cambia el esquema, en
un ADR. Bloquea la semántica de `vigente` / `aplicado` / `registrada`, no una
rebanada de UI.

## Flujo

El PRD es la toma de requisitos; el backlog sale de él. El ADR no es una fase
previa: es el registro de la decisión **in situ**, cuando la rebanada la
necesita.

```text
PRD (qué y por qué) → backlog (rebanadas y estado)
                    → ADR + dominio (decisiones y reglas al abrir la rebanada)
                    → código + tests → handoff
```

- El PRD no se reescribe al implementar; se ajusta si cambia el alcance.
- El ADR se escribe cuando hay una decisión que tomar, no para llenar una etapa.
- El dominio es la verdad de negocio que el código debe cumplir.
- El backlog es el único lugar donde vive el estado `por_hacer` / `en_curso` /
  `terminado`.

## Plantilla

```text
# PRD — <Dominio>

- Dominio: <contexto de app/Dominio>
- Backlog: ../backlog/<dominio>.md
- Reglas: ../dominio/<paginas>.md
- ADR: <ids>

## 1. Problema
Qué duele hoy y qué resultado se espera. Sin solución técnica.

## 2. Actores
Quién usa esto y qué puede hacer. Enlaza a ../dominio/acceso.md.

## 3. Alcance
Dentro: lo que esta entrega incluye.
Fuera: lo que explícitamente no incluye.

## 4. Historias de usuario
Como <actor>, quiero <acción> para <resultado>.

## 5. Casos de uso
Cada uno con: actor, disparador, precondiciones, flujo principal, excepciones.
El disparador se explicita cuando no coincide con el nombre del caso (jobs,
cierres, eventos del sistema); en un caso iniciado por el usuario, el título ya
lo nombra.

## 6. Reglas de negocio
Enlace a ../dominio/. No copiar estados, transiciones ni invariantes.

## 7. Criterios de aceptación
Verificables, uno por rebanada. Es lo que usa el test y la revisión.

## 8. Requisitos no funcionales
Autorización, auditoría, rendimiento, datos personales.

## 9. Dependencias
Rebanadas, ADR o esquema que deben existir antes.

## 10. Preguntas abiertas
Lo que falta decidir. Si bloquea una rebanada, se resuelve antes del DoR.
```

## Reglas

- Un PRD por dominio, no por rebanada.
- El PRD no duplica `docs/dominio/`; lo enlaza.
- Un cambio de alcance se escribe acá antes de implementarlo.
- Los criterios de aceptación son la fuente de los tests y del DoD.
