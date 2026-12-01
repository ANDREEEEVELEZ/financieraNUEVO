# PRD — Reportes y jefaturas

- **Dominio:** transversal (`Cartera`, `Cobranza`, `Mora`)
- **Backlog:** `../backlog/README.md` — tablero `../backlog/reportes.md` al abrir R8.1
- **Reglas:** `../dominio/cartera.md`, `../dominio/pago.md`,
  `../dominio/caja.md`, `../dominio/mora.md`
- **ADR:** 0002, 0006

## 1. Problema

Las jefaturas no tienen una vista consolidada para decidir: cuánta cartera hay
por asesor, cuánto se recaudó en el período y cuánta mora está abierta. La
información existe en tablas distintas, pero leerla exige consultas manuales o
depende de que alguien arme un Excel. Sin una definición de período y de
agregados, dos reportes distintos dan números distintos.

## 2. Actores

| Actor | Alcance |
|---|---|
| `Jefe de creditos` | Panel y exportaciones globales |
| `Jefe de operaciones` | Panel y exportaciones globales |
| `Asesor` | Sólo su cartera, si se habilita el panel propio |
| `super_admin` | Todo, con policy |

## 3. Alcance

**Dentro**

- Panel de jefaturas con cartera, recaudación y mora del período (R8.1).
- Agregados por asesor y por grupo (R8.1).
- Exportación de cartera y cobranza con permisos de jefatura (R8.2).
- Definición explícita del período y de cada métrica.

**Fuera**

- Business intelligence, cubos o series históricas.
- Contabilidad formal, balances y conciliación bancaria.
- Reportes de mora detallados: viven en el PRD Mora (R7.2).
- Panel propio del asesor: no está en el roadmap; se decide con la pregunta 2.

## 4. Historias de usuario

- Como Jefe de créditos, quiero ver la cartera por asesor con su mora, para
  detectar dónde intervenir.
- Como Jefe de operaciones, quiero ver la recaudación del período contra la caja,
  para saber si el dinero cuadra.
- Como jefatura, quiero exportar cartera y cobranza, para compartir el corte sin
  dar acceso al sistema.
- Como jefatura, quiero que el panel cargue con datos reales y sin una consulta
  por asesor, para que sea usable.

## 5. Casos de uso

### CU-1 — Ver panel de jefaturas

- **Actor:** JC, JO.
- **Precondiciones:** rol de jefatura; período seleccionado.
- **Flujo:** muestra cartera (grupos, integrantes, saldo), recaudación (pagos
  registrados) y mora (cuentas abiertas) del período; permite filtrar por asesor
  y por grupo.
- **Excepciones:** sin rol de jefatura → 403; el asesor no ve el panel global.

### CU-2 — Exportar

- **Actor:** JC, JO.
- **Precondiciones:** mismo permiso que el panel.
- **Flujo:** genera un archivo con las columnas del reporte y el período en el
  nombre; registra quién exportó.
- **Excepciones:** un export sin permiso → 403; el archivo no se sirve desde
  `public/`.

### CU-3 — Conciliar recaudación

- **Actor:** JO.
- **Flujo:** compara la suma de pagos registrados con los ingresos de caja del
  período y muestra la diferencia.
- **Excepciones:** una diferencia distinta de cero se muestra como alerta, no se
  corrige automáticamente.

## 6. Reglas de negocio

No se copian. Fuente: `../dominio/pago.md` §6, `../dominio/caja.md` §6 y
`../dominio/mora.md` §7.

Los valores son derivados: no se guardan tablas de totales. Un reporte es una
consulta, no una proyección materializada.

## 7. Criterios de aceptación

| Rebanada | Criterio |
|---|---|
| R8.1 | El panel muestra cartera, recaudación y mora del período con datos reales; el número de consultas no crece con la cantidad de asesores; JC y JO ven todo y el Asesor no ve el panel global |
| R8.1 | El período es explícito y visible; dos consultas con el mismo período dan el mismo número |
| R8.2 | La exportación de cartera y cobranza respeta el mismo permiso que el panel; el archivo se genera desde `storage/app` y se sirve por controlador; queda registro del actor que exportó |
| R8.1 | La conciliación cobranza vs. caja muestra la diferencia del período y no la corrige sola |

## 8. Requisitos no funcionales

- Agregados en SQL; prohibido una consulta por asesor.
- Índices por fecha de pago, fecha de vencimiento y asesor.
- Exportaciones con MIME y tamaño controlados; sin datos personales innecesarios.
- Rate limit en exportaciones.
- Importes formateados desde céntimos; no se recalcula dinero en la vista.

## 9. Dependencias

- R6.1–R6.2: pagos y caja.
- R7.1: mora devengada.
- R1.1 y R3.x: cartera y grupos.
- R9.1: policies de jefatura.

## 10. Preguntas abiertas

1. ¿El período es mes calendario, quincena o rango libre? Afecta todos los
   números.
2. ¿El Asesor tiene panel propio o sólo ve sus listados operativos?
3. ¿Formato de exportación: CSV, XLSX o ambos?
4. ¿Se necesita un corte histórico guardado o siempre se recalcula?
