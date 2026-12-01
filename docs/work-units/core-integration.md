# Core integration: baseline consumers and financial integrity

The existing application now reads the approved schema instead of compatibility
columns or duplicate financial tables. This is foundational integration, not the
implementation of the two new debt-management features or a completed lending
workflow.

## Review path

1. `PagoService`, its regression tests and the shared loan portfolio scope.
2. Domain deletion protection, immutable financial records and append-only history.
3. Portfolio forms, read-only loan screens, payments and report authorization.
4. The migration baseline and ADR 0001.

## Functional work units (ODD)

| Unit | Deliverable | Evidence |
| --- | --- | --- |
| Baseline prerequisite | 18 domain tables, view, restrictive references and constraints | `BaselineSchemaTest`; fresh/seed/rollback verified on the test database |
| Portfolio | Schema-backed people/advisor/client/group forms, logical retirement, transactional membership history | `CarPersonalResourcesTest`, model tests, `GestionIntegrantesTest`, `DomainDeletionTest` |
| Financial contracts | Typed relationships, decimal strings, enum states, read-only projections, append-only loan history | `FinancialRelationsTest`, `PrestamoTest`, `MoraTest` |
| Collection and reversal | Exact component allocation, same-loan checks, rollback, serialized writes, original cash reconciliation and counterentry | `PagoTest`, `FinancialDeletionSafetyTest` |
| Application surface | Protected portfolio reports, loan-specific contracts, corrected panel, retired unsafe assistant/debug endpoints | `CoreRouteSecurityTest`, `PortfolioConsistencyTest`, `PanelAsesorTest`, `FinancialResourcesTest` |

Each unit contains behavior, tests and its work-unit notes. Suggested commit
boundaries are these functional deliverables, not separate model/test/doc commits.
Some units exceed the usual 400-line review budget because they replace an
incompatible schema and its consumers. No PR or oversized integration merge has
been opened; splitting actual delivery remains pending the repository hook.

## Important corrections

- An active loan cannot become cancelled through `delete()`. Deleting a quota
  cannot forgive debt. Posted payments and cash entries require explicit reversal.
- Payment and allocation amounts/identity cannot be rewritten with normal Eloquent
  update APIs. Only their one-way reversal state transition is admitted. Raw SQL
  remains outside application-model protections and requires restricted DB access.
- Reversal uses the persisted payment's loan, never an untrusted or stale caller
  attribute. It requires a consistent distribution and original cash income.
- Portfolio ownership has one predicate: direct advisor wins; the group advisor
  is used only when the loan's direct advisor is null. Group reassignment does not
  disclose earlier loans to the new advisor.
- Retired advisors cannot reach the panel, collect or export protected data.
- The panel nets payment components per quota before summing. Payments of cancelled
  quotas do not consume another quota's balance, and partial mora collections reduce
  the remaining mora instead of displaying the original accrual as outstanding.
- A fully paid quota retaining an old `vencida` state cannot make a mixed group
  installment overdue. Only overdue quotas with outstanding capital or interest
  count; genuinely unpaid overdue components retain that classification.
- Monetary computations use integer cents or SQL `DECIMAL`; PDF/HTML rendering
  preserves decimal strings without float conversion or a BCMath requirement.
- Component aggregation uses two queries per affected quota rather than one query
  per component in each phase. A two-quota regression test reduces those aggregate
  queries from eight to four.
- All Laravel tests check the database target before database refresh, including
  rejection of a cached configuration pointing at the application database.

## Deliberately unavailable operations

- Loan creation, editing, approval, signature and disbursement UI remain disabled
  until their explicit workflow services and product validations are implemented.
  Loan listing and detail are read-only; they do not expose the old model methods.
- No contract with an empty or undefined schedule is generated. Before enabling
  pre-disbursement signing, implement a contractual schedule preview rather than
  creating debt prematurely or guessing interest/insurance terms.
- Separate income/expense resources and the unsafe generated-SQL assistant are
  retired. The cash ledger is read-only; payment writes go through `PagoService`.
- Partial debt adjustments, separation/rescue, product-calculation semantics and
  their new controllers/services are still out of scope. Do not silently fill the
  unresolved business rules with defaults.

The advisor panel displays the latest 100 filtered loans and totals those rows;
it is not an unlimited accounting report. No production/local application database
was reset or migrated. Only `financiera_pruebas` was used for destructive checks.

## Verification and delivery

- Before integration: **44 failed, 23 passed**.
- After integration and regression hardening: **159 passed, 719 assertions**.
- A subsequent test-inventory audit removed the inherited `true is true` example;
  it exercised no application behavior. The remaining suite was rerun with
  **158 passed / 718 assertions in 21 files**. The count is evidence, not a target
  or a claim of feature coverage.
- After the authorized audit-FK naming correction and retained attribution probes:
  **159 passed / 742 assertions**.
  The additional case checks the renamed user references, their actual foreign
  keys and persisted payment attribution. The schema file now declares its
  **23 cases / 196 assertions** with Pest; the earlier assertions are retained.
- Independent verification found no reproducible blockers in this naming change.
  It also reported one unnamed unsuccessful full-suite run without retained
  failure diagnostics; subsequent passes do not explain that isolated event.
- Actor columns consistently use `registrado_por_id`, `creado_por_id`,
  `ejecutado_por_id` and `subido_por_id`. Original migrations, models, service,
  factories, fixtures and ADR were updated together; no application DB reset ran.
- After the mixed overdue-state projection regression: **161 passed / 750
  assertions**; schema **25 cases / 204 assertions**, including the positive
  outstanding-overdue case. Previous verification counts above remain history.
- Laravel Pint formatted/checked **129 changed PHP files**; `git diff --check`
  is part of the final check.
- No legacy test suite was skipped or deleted to manufacture a green result.
  Obsolete schema expectations were replaced with actual behavior contracts; the
  old unconditional `expect(true)` loan test was replaced with assertions.

### RDD and ordinary repository policy

The prerequisite staged baseline was reviewed through gentle-ai's native RDD
lifecycle with four lenses. Native admission reported approval and its exact
acknowledgement burned that transaction (`review-8b2cba3fec0bab40`). This is review
history, not a reusable receipt or delivery authority, and it does not cover the
subsequent core changes.

The attempted baseline commit was refused by GGA: the OpenCode provider returned
an ambiguous response instead of its required status line. The hook was not
bypassed, disabled or made non-strict. No commit, push, merge or PR was produced.
Final native RDD review must bind the completed core candidate separately; its
candidate-specific consent and ordinary repository delivery remain independent.

After the actor-FK/Pest corrections, a reduced schema prefix passed 23 cases /
196 assertions in isolation. GGA then returned a valid `STATUS: FAILED` for
framework infrastructure (`users.active`, the unchanged session FK definition,
and the original multi-table framework migration). No commit was created and
no hook was bypassed. Resolving domain-rule applicability to preserved Laravel
infrastructure is an explicit pending decision, not permission to rewrite it.

That scope decision was subsequently approved explicitly and documented in
`AGENTS.md`, without changing `.gga` or its strict mode. The cash-derived overdue
state regression was reproduced and fixed with its paired regression cases. GGA
then passed and schema prefix `45c7e72` was committed locally. Its native four-lens
review was approved and exactly acknowledged (`review-bf7742f88c7e3808`); native
readback confirmed authority burned. This closes that schema prefix only. The
remaining staged core integration is not covered and must continue through its
own local work units. No push, PR, merge or application DB migration occurred.

The identity/retirement prefix subsequently passed six focused cases with 16
assertions and an independent combined schema/identity run of 31 cases / 220
assertions. Strengthened assertions stay in the existing advisor case; the full
working integration remains at 161 cases, now with 753 assertions. This count
does not describe an independently deployable identity-only prefix.

The P1 hook review then exposed a cancelled-save event defect. Retirement now
emits `deleted` only after persistence succeeds; a saving veto returns false and
leaves the stored row unchanged without announcing a retirement. The regression
also checks that successful observers see the already-persisted inactive state.
Latest full-integration proof: **162 passed / 757 assertions**; focused P1 proof:
**7 passed / 20 assertions**. The strict commit hook and native P1 review remain
separate pending steps; earlier verification counts above are historical.
