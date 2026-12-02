# Work unit: portfolio consistency

- **Branch:** `fix/portfolio-consistency`
- **Scope:** one portfolio rule for loans across Filament resources, policies,
  PDF reports and the advisor panel.
- **Out of scope:** payment lifecycle changes, `PagoService`, `Money`, model
  immutability, new services, and historical ownership migrations.

## 1. Problem

Portfolio access had three different implementations:

- `PagoService::registrar()` compared `prestamos.asesor_id` against the actor's
  advisor profile only.
- `PrestamoPolicy` and `PagoPolicy` used the same direct-advisor comparison.
- `PrestamoResource` and `PagoResource` used a direct-first rule with a group
  fallback when `prestamos.asesor_id` was null.
- The PDF reports and the advisor panel used a broad `OR` over
  `prestamos.asesor_id` and `grupos.asesor_id`.

The broad `OR` let an advisor who took over a group read payments and contracts
of loans whose direct advisor was still someone else. It also meant an advisor
could browse a fallback loan in the UI while `PagoPolicy` denied its payments.

## 2. Single portfolio scope

`Prestamo::scopeVisiblePorUsuario(Builder $query, User $user)` is now the only
portfolio rule.

Resolution order:

1. `User::hasActiveAccess()` must pass. Inactive accounts, inactive advisor
   profiles and unknown roles produce an empty result (`whereRaw('1 = 0')`).
2. `super_admin`, `Jefe de operaciones` and `Jefe de creditos` see every loan.
3. An `Asesor` must have an active advisor profile. Without one the result is
   empty.
4. A loan is visible when `prestamos.asesor_id` matches the advisor.
5. The group fallback applies **only** when `prestamos.asesor_id` is null:
   `grupo.asesor_id` must match the advisor.

Direct ownership always wins. Reassigning `grupo.asesor_id` never grants access
to a loan that still points to another advisor.

## 3. Consumers

All of these call the same scope:

- `PrestamoResource::getEloquentQuery()`.
- `PagoResource::getEloquentQuery()` and `PagoResource::prestamoOptions()`.
- `PrestamoPolicy::view()` and `PrestamoPolicy::viewAny()`.
- `PagoPolicy::view()`; `create`, `update`, `delete` and `reverse` keep their
  previous role and active-access checks.
- `ContratoGrupoController::authorizeLoan()`.
- `PagoPdfController::exportar()` and `MoraPdfController::exportar()`.
- `AsesorPage::getViewData()` and its portfolio query.

The report controllers still reject inactive or profile-less users with `403`,
then filter rows with the shared scope. They no longer fall back to a broad
group `OR`.

`PagoPdfController` no longer enables `isPhpEnabled` on DomPDF; the PDF views do
not execute PHP and the option was unnecessary.

## 4. Advisor panel

The panel query is built with `DB::table('prestamos as p')`. It now receives the
visible loan IDs from the shared scope as a subquery and applies
`whereIn('p.id', ...)`. The previous `p.asesor_id OR g.asesor_id` filter leaked
loans after a group was reassigned. Counts of groups and clients keep using the
advisor profile ID and do not expose loans.

## 5. Tests

New file: `tests/Feature/PortfolioConsistencyTest.php`.

```bash
flock /tmp/opencode/ec-baseline/tests.lock php artisan test \
  tests/Feature/PortfolioConsistencyTest.php
```

Result: **6 tests, 39 assertions, all green**.

Cases:

- Direct advisor ownership survives a group reassignment.
- The group fallback applies only when the loan has no direct advisor; a null
  advisor with a foreign group is not visible.
- Unknown roles, users without an advisor profile and inactive profiles fail
  closed.
- After a group reassignment, the new group advisor cannot read the historical
  payment, mora row, contract or advisor-panel row, while the direct advisor
  still can.
- Both Filament resources resolve the same direct-first portfolio for advisors
  and supervisors.
- The owning advisor can browse the loan, collect through `PagoService` and see
  the resulting payment.

Regression run:

```bash
flock /tmp/opencode/ec-baseline/tests.lock php artisan test
```

Result: **153 tests, 707 assertions, all green**.

Formatting:

```bash
vendor/bin/pint --test <changed files>
```

Result: **10 files clean**.

## 6. Parent integration

The parent work unit updates `PagoService::registrar()` to authorize the actor
with the same scope:

```php
Prestamo::query()
    ->visiblePorUsuario($actor)
    ->whereKey($loan->id)
    ->exists();
```

This work unit does not modify `PagoService`, `Money`, payment immutability or
any model retirement rule. Payment immutability tests are updated separately by
the parent.
