# Work unit: financial UI (loans, payments, movements)

## Scope

This unit adapts the Filament financial surface to the approved 18-table
baseline. It owns only the loan, payment and cash-movement resources, the loan
policy, the panel dashboard view and their tests. Models, services, middlewares
and the remaining resources belong to the parent integration unit.

Everything here is read-only except payment registration and payment reversal,
which delegate to `App\Services\PagoService`. No screen writes a financial row
through Eloquent.

## Loans (`PrestamoResource`)

The resource lists the new schema columns only:

- `tipo`, `producto_financiero`, group or client owner, advisor, requested /
  approved / final amounts, `estado` enum, request date.
- Detail page built with an infolist: product, type, group/client, advisor,
  amounts, rates, frequency, installment count and the four lifecycle dates.
- Contract action points to `contratos.prestamos.imprimir` and is only visible
  when the loan is `aprobado`. No call to the removed group contract route.

Writes are intentionally absent. `create` and `edit` pages were deleted and the
routes are gone (`/dashboard/prestamos/create` and `.../{record}/edit` return
404). `PrestamoPolicy::create`, `update` and every delete/restore/replicate
ability return `false` until an approved loan workflow service exists. The UI
must not fake approval, disbursement, signature or fee calculation.

Portfolio rules (`PrestamoPolicy` and the resource query):

- `super_admin`, `Jefe de operaciones` and `Jefe de creditos` see the whole
  portfolio.
- `Asesor` sees loans whose `prestamos.asesor_id` matches their profile.
- When the direct advisor is null, the fallback is the group owner
  (`grupos.asesor_id`).
- An advisor without profile, an unknown role or an unauthenticated request
  gets an empty list; a foreign loan is not resolvable by URL (404). The detail
  route resolves through the portfolio query, so it never leaks ownership.

## Payments (`PagoResource`)

- List columns: loan owner, amount, method, payment date, detail count, state
  and the user who registered it.
- The list is scoped with the same portfolio rules as loans; an advisor without
  profile or with an unknown role sees nothing.
- `Registrar pago` form collects the active loan, amount, method, optional
  operation code and a multi-installment distribution with
  `cuota_individual_id`, `monto_capital`, `monto_interes` and `monto_mora`
  strings. The installment choices are limited to quotas of the selected loan.
- `CreatePago::handleRecordCreation()` calls
  `PagoService::registrar(Prestamo, User, string $monto, array $detalles,
  string $metodo = 'efectivo', ?string $codigo = null)` and returns its `Pago`.
  The page never calls `Pago::create()` or writes `DetallePago` rows.
- `Anular` uses a motivo form and calls `PagoService::anular(Pago, User,
  string $motivo)`. It is visible only to users allowed by `PagoPolicy::reverse`
  (`super_admin`, `Jefe de operaciones`, `Jefe de creditos`).
- The 600-line legacy resource, `EditPago`, `GrupoDetallePagos` and
  `PagosStatsWidget` were deleted. Only index and create routes are registered.

## Cash movements (`MovimientoFinancieroResource`)

`IngresosResource` and `EgresosResource` (and their pages/widgets) were removed.
They read the retired `ingresos` and `egresos` tables.

One replacement screen lists `movimiento_financiero` rows: `tipo` (ingreso /
egreso), `monto`, `fecha`, `concepto`, reference (`referencia_tipo #id`) and
the user in `creado_por_id`. Money is displayed from the `decimal:2` cast; there is
no float conversion and no manual total calculation.

The resource is read-only by construction: `canViewAny()` requires an active
`super_admin`, `Jefe de operaciones` or `Jefe de creditos`; `canCreate`,
`canEdit`, `canDelete` and `canDeleteAny` return `false`, and only the index
page exists. Movements are written exclusively by the services that own them
(for example `PagoService`). No model or migration was changed in this unit.

## Dashboard

`resources/views/vendor/filament-panels/pages/dashboard.blade.php` was replaced.
The previous file queried removed columns and tables (`nombre_grupo`,
`estado_cliente`, `monto_pagado`, `prestamo_individual`, `cuota_grupal`) and did
manual financial arithmetic inside the view.

The new view performs no database query beyond the authenticated user's roles.
It renders a welcome block and shortcut cards, each guarded by the matching
policy (`PrestamoPolicy`, `PagoPolicy`, `GrupoPolicy`, `ClientePolicy`) or by an
explicit administrative role check for movements and advisors. An unknown role
sees no cards instead of a 500.

## Removed legacy routes

| Route | Result |
| --- | --- |
| `GET /dashboard/prestamos/create` | 404 (no create page) |
| `GET /dashboard/prestamos/{record}/edit` | 404 (no edit page) |
| `GET /dashboard/pagos/{record}/editar` | 404 (old edit page removed) |
| `GET /dashboard/ingresos` | 404 (resource removed) |
| `GET /dashboard/egresos` | 404 (resource removed) |
| `GET /dashboard/movimiento-financieros/create` | 404 (read-only resource) |

The supported routes are `/dashboard/prestamos`, `/dashboard/prestamos/{record}`,
`/dashboard/pagos`, `/dashboard/pagos/crear` and
`/dashboard/movimiento-financieros`.

## Tests

`tests/Feature/FinancialResourcesTest.php` covers:

1. Loan list populated with one group loan and one individual loan, plus the
   detail page amounts.
2. Foreign portfolio: the list omits the other advisor's loan and its detail
   URL returns 404; an advisor without profile gets 403.
3. Group-owner fallback when the loan has no direct advisor.
4. Payment registration through the Filament create page, asserting the service
   path: `pagos`, `detalles_pago`, quota state and one `movimiento_financiero`
   ingreso row.
5. Payment reversal through the list action, asserting the reversal movement
   and the restored quota state.
6. Cash movement list: visible to a supervisor, forbidden to an advisor and
   without a create route.
7. Dashboard: 200 for supervisor and advisor, with no movement shortcut for the
   advisor.
8. Legacy write/ingresos/egresos routes return 404.

Command (database tests run under the shared lock):

```bash
flock /tmp/opencode/ec-baseline/tests.lock php artisan test tests/Feature/FinancialResourcesTest.php
```

Result: 8 passed, 51 assertions. Full suite after this unit: 135 passed,
632 assertions.

## Deferred (not implemented here)

- Loan approval, rejection, signature and disbursement workflow service, and
  loan creation/editing screens. `PrestamoPolicy` denies writes until then.
- Interest, mora or fee calculation algorithms.
- Payment export, receipt printing and payment detail modal.
- A dedicated `MovimientoFinancieroPolicy`; authorization is enforced today in
  the resource (`canViewAny` plus read-only overrides) because policies are
  owned by the parent unit.
