# Work unit: panel and route integration with the schema baseline

## Scope

This unit adapts the application surface that reads the approved baseline schema:
the advisor panel, the read-only mora snapshot, the contract and PDF endpoints, and
the route table. It does not create finance models, services, migrations or ADRs.

## Routes

| Before | After | Notes |
| --- | --- | --- |
| `GET /contratos/grupo/{grupoId}` | `GET /contratos/prestamos/{prestamo}` | The URL now identifies the loan, not the current members of a group. Route model binding plus an explicit portfolio check. |
| `GET /pagos/exportar/pdf` | `GET /pagos/exportar/pdf` | Protected by authentication, active-user check and role. The query uses `Pago::prestamo` instead of the removed group quota chain. |
| `GET /moras/exportar-pdf` | `GET /moras/exportar-pdf` | Protected the same way. The report reads `CuotaIndividual` rows with a persisted `Mora`. |
| `GET /` | `GET /` | Redirects to the named Filament login route. |
| `GET /force-auth/{email}` | removed | It authenticated any account by email without a password. |
| `GET /fix-routes` | removed | It executed cache and route Artisan commands from an HTTP request. |
| `GET /generar-esquema` | removed | It exposed and persisted the database schema. |
| `GET /auth-check`, `GET /check-filament`, `GET /force-logout`, `GET /logout` | removed | Debug, forced-login and GET-logout surfaces. Filament owns logout. |

A named `login` redirect to the Filament login is kept so Laravel's `auth`
middleware has a stable guest redirect.

## Authorization and fail-closed rules

- Contract and PDF routes require `auth`, `CheckUserActive` and one of
  `super_admin`, `Jefe de operaciones`, `Jefe de creditos` or `Asesor`.
- The contract action also consults `PrestamoPolicy::view`. An advisor without a
  matching `Asesor` profile, or with a loan outside their portfolio, receives 403.
- Payment and mora exports deny an advisor with no `Asesor` profile instead of
  returning the whole portfolio.
- PDF views read the new relationships only. They never fall back to group quota
  IDs or to the removed `PrestamoIndividual` shape.

## Advisor panel

`AsesorPage` renders one row per loan in the current advisor's portfolio:
loan, group, client, loan state, total capital plus interest, remaining capital
and interest, registered payments and remaining mora. Portfolio filtering uses
the shared direct-advisor-first loan scope. Money totals are computed with SQL
`DECIMAL` aggregates; no float arithmetic or BCMath dependency is used. Payments
are pre-aggregated per installment before joining debt, and cancelled debt never
consumes the balance of another installment. Totals refer to the latest 100
filtered loans displayed on the page, not an unrestricted financial report.
The page performs no writes during GET.

## Mora page

`Moras` is a read-only snapshot. It lists persisted `moras` rows with their
`dias_atraso`, `monto_mora`, `fecha_calculo` and `estado`. It no longer updates
loans, creates mora rows, recalculates a fee or uses a magic accessor. Filters are
read-only. Export delegates to the mora report.

## Assistant retirement

`consultas_asistente` is not part of the 18 approved tables. The following
surfaces were retired:

- `ConsultaAsistente` model and its factory.
- `AsistenteController` schema generator.
- All SQL generation and execution code in `AsistenteVirtual`.

`AsistenteVirtual` remains as a tombstone page with `canAccess() === false` and
navigation disabled, so the panel cannot reach an SQL executor. The retired
routes return 404 and the page returns 403.

## Tests

| Previous test | Current test |
| --- | --- |
| `tests/Feature/ExampleTest.php` expecting HTTP 200 on `/` | Asserts the redirect to the Filament login route. |
| `tests/Unit/ConsultaAsistenteTest.php` persistence tests | Retirement contracts: no table, no model, no controller, page inaccessible, navigation disabled. |
| `tests/Unit/PanelAsesorTest.php` (5 cases) | Same five behaviours through the real Filament route and baseline relations: group/client, total capital plus interest, capital balance after payments, payment amount, persisted mora amount/state. |
| new `tests/Feature/CoreRouteSecurityTest.php` | Root security routes are gone, contracts are authenticated and portfolio-scoped, old group URL is 404, PDFs fail closed without an advisor profile, and a mora GET does not mutate the snapshot. |

All database tests run under `flock /tmp/opencode/ec-baseline/tests.lock`.

## Integration follow-up (resolved by the core integration)

- Finance models and factories (`Prestamo`, `Participacion`, `CuotaIndividual`,
  `Pago`, `DetallePago`, `Mora`, `ProductoFinanciero`) are owned by the parent
  integration unit. The panel and contract tests need them to build a portfolio.
- The obsolete group-contract links were removed; contracts are selected by loan.
- `CheckUserActive` and `User::hasActiveAccess()` now use the canonical advisor
  state. Retired advisors cannot reach the panel or protected exports; regression
  tests cover both entry points.
- `App\Models\User` did not implement `Filament\Models\Contracts\FilamentUser`.
  Filament's `Authenticate` middleware aborts with 403 for any panel user when
  `app.env` is not `local`, so the dashboard was unreachable outside a local
  environment. The contract was added on `User` and the temporary debug logging
  in `canAccessPanel` was removed, because the panel tests cannot run without it.
  This is the only file changed outside the unit's own list.

## Verification

`tests/Feature/ExampleTest.php`, `tests/Feature/CoreRouteSecurityTest.php`,
`tests/Unit/ConsultaAsistenteTest.php` and `tests/Unit/PanelAsesorTest.php` pass
together: 18 tests, 41 assertions.
