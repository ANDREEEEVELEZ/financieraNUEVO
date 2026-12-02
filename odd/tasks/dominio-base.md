# Dominio base

Rama: `chore/dominio-base`, creada desde `feat/asesores-cartera` en `cc67890`.
Entrega: cadena local autorizada; sin push, PR ni merge. Runner: Pest sobre MySQL
`financiera_pruebas`.

> Cierra la brecha de ADR 0002: la zona `app/Dominio` no existía y la regla de
> dependencia era una promesa, no una propiedad del código. No mueve servicios,
> modelos ni enums: ADR 0002 §4 dice que `app/Services` migra rebanada por
> rebanada, sin reescritura masiva.

## Pack de contexto

```text
Leer:
  docs/adr/0002-monolito-modular.md §2–§4
  app/Enums/EstadoRegistro.php (enum puro, sin imports)
  tests/Pest.php
No leer:
  docs/dominio/mora.md, cuota.md, pago.md, caja.md
  app/Services/*
  app/Filament/*
Decisiones:
  ADR 0002 §2.1 — Dominio -> nada; Aplicacion -> Dominio + Models + DB
  ADR 0002 §2.3 — Dinero en céntimos; reparto por cociente y resto
  AGENTS.md — tests con el código, un solo trabajo lógico por commit
Estado:
  rama: chore/dominio-base desde cc67890
  código: T1–T3 entregados
  siguiente: R1.2 en sesión nueva, desde esta rama
Handoff:
  `app/Dominio` existe y está protegido por test. `Dinero` es el primer objeto
  de valor. R1.2 no toca montos, pero puede importar `App\Dominio\Dinero` si
  alguna validación lo necesita.
```

## Specs

- **S1 — Zona real.** `app/Dominio` existe y no importa framework ni adaptadores.
- **S2 — Dinero.** `Dinero` opera en céntimos enteros, convierte en el borde y
  reparte con cociente y resto.
- **S3 — Guardarraíl.** Un test automático falla si `app/Dominio` importa
  `Illuminate`, `App\Models`, `App\Aplicacion`, `App\Services`, `App\Filament`,
  `App\Http` o `App\Policies`.

## Tasks

| Task | Specs | Resultado esperado |
|---|---|---|
| T1 — Objeto de valor | S2 | `app/Dominio/Dinero.php` + tests puros |
| T2 — Guardarraíl | S1, S3 | Test de arquitectura que falla con una sonda |
| T3 — Cierre | todas | Pint, focused, suite completa, commit convencional |

## Evidencia

`Risk: item 1` (regla de dominio y dinero). High-risk: el tipo que evita
aritmética decimal incorrecta y el guardarraíl que impide que la zona se
contamine.

## Log

- L1 — 2026-12-01, usuario: «resuelve el ADR 0002 para pasar al r.1.2». Se
  interpreta como ejecutar la zona de dominio sin reescritura masiva, según los
  cinco puntos acordados.
