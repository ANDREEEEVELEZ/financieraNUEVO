# AGENTS.md — Emprende Conmigo SAC (EC)

Rules for AI agents and for code review (GGA reads this file). Every rule here is
checkable on a diff. If a rule does not apply to the change, ignore it instead of
inventing an issue.

Report defects caused by the candidate, including regressions in unchanged
consumers. Pre-existing issues outside the diff are follow-up advisories, not
reasons to demand unrelated changes before accepting this candidate.

## Project

- Laravel 12, PHP 8.4, Filament 3.3, MySQL 8.4, Vite 6 + Tailwind 4.
- Tests: Pest 3. Style: Laravel Pint (PSR-12 + Laravel preset).
- Domain language is Spanish: `Prestamo`, `Cuota`, `Mora`, `Cliente`, `Asesor`,
  `Grupo`, `Pago`. Keep those names in models, tables and UI.
- Code identifiers, comments and code docs are in English. Commit messages, ADRs
  (`docs/adr`) and user-facing copy are in Spanish.
- Roles: `super_admin`, `Asesor`, `Jefe de operaciones`, `Jefe de creditos`.
  There is no `Cajero` role: the advisor collects from their portfolio, the
  Jefe de operaciones registers the disbursement.

## Domain and infrastructure scope

- The 19 domain tables are defined by `docs/esquema.md`. Domain state, Spanish table naming
  and one-table-per-migration rules apply to those entities, not framework storage.
- Preserve standard Laravel infrastructure: `users`, `password_reset_tokens`,
  `sessions`, cache/queue tables and permission-package tables. Do not add domain
  `estado` columns or split their existing framework migrations to satisfy domain
  conventions. The approved user activation field is the boolean `users.active`.
- Existing infrastructure definitions outside the changed behavior remain intact.
  In particular, the unchanged indexed, nullable `sessions.user_id` definition is
  not a request to add a constraint. New or changed FK definitions still require
  the applicable explicit constraint/deletion policy; domain FKs keep `_id` names.
- This scope does not exempt infrastructure from security, authorization, secret
  handling or validation requirements, and does not change GGA's strict mode.

## Commands

```bash
composer dev                 # serve + queue + vite
php artisan test             # Pest
vendor/bin/pint --dirty      # format only changed files
php artisan migrate          # local MySQL container must be running
```

## Non-negotiable rules

1. **No secrets in code.** Never commit `.env`, keys, tokens or credentials.
   Read configuration through `config()` / `env()` only in `config/*.php`.
2. **A migration describes the final schema, not a sequence of fixes.** While the
   project has no production data, edit the migration file in place instead of
   stacking `ALTER TABLE` patches. A new `ALTER` migration is only allowed once
   real data exists. `migrate:fresh --seed` must stay clean.
3. **Money is never a float.** Use `decimal` columns and cast to `decimal:2`.
   Arithmetic on money must be explicit, not implicit float math. In
   `app/Dominio`, money uses integer cents through the `Dinero` value object;
   decimal strings are only the storage and transport boundary (ADR 0002).
4. **Every Filament resource and every controller action must be authorized.**
   A policy must exist and be enforced. `super_admin` bypass is not a reason to
   skip the policy.
5. **Validation belongs in FormRequest or Filament schema**, not in the controller
   body. No `request()->all()` passed straight to `create()` or `update()`.
6. **No `dd()`, `dump()`, `var_dump()`, `print_r()`, or debug logging** left in a
   diff. Use `Log::debug` behind a config flag if genuinely needed.
7. **No commented-out code.** Delete it; Git remembers.
8. **No `$guarded = []`.** Declare `$fillable` explicitly.
9. **No raw SQL with interpolated values.** Use bindings or the query builder.
10. **Blade output with `{{ }}`.** `{!! !!}` only for trusted, already-sanitized
    HTML, and that case must be justified in the diff.
11. **Every domain entity carries `estado`.** No domain table is created without
    it, except append-only logs such as `prestamo_historial`, which are neither
    edited nor deleted.
12. **No physical deletes.** `delete()` and `DROP` on domain rows are forbidden;
    a record is retired by changing its `estado`. Deleting destroys the audit
    trail.
13. **State values are data.** Store lowercase `snake_case` (`pendiente`,
    `en_mora`) and cast to a PHP enum (`EstadoPrestamo::Pendiente`) on the
    model. Never mix casing, never compare raw strings in the UI.

## Architecture

Respect the structure that already exists. Do not introduce new layers while
fixing a feature.

- `app/Models` — Eloquent models. Relationships and scopes only; no HTTP logic.
- `app/Filament/Dashboard/Resources` — admin UI. Forms in `form()`, tables in
  `table()`, no business logic.
- `app/Dominio` — framework-free domain code: enums, value objects, transitions
  and invariants. It must never import `Illuminate` (ADR 0002).
- `app/Aplicacion` — application services, one folder per context. `app/Services`
  moves here slice by slice; both may coexist until a slice migrates its service.
- `app/Services` — business logic that spans more than one model or touches money.
- `app/Http/Controllers` — thin: validate, delegate, return.
- `app/Policies` — Filament Shield policies. Keep them in sync with resources.
- `database/migrations` — one file per domain table, final schema only; preserve
  existing framework migration grouping as described above.
- `docs/adr` — decision records. A domain-model change ships with an ADR, not
  with a comment in the code.

Dependency rule (ADR 0002): `Dominio` depends on nothing; `Aplicacion` may use
`Dominio` and Eloquent; adapters (`Filament`, `Http`) may use both. Enforced in
review by `grep -rn "use Illuminate" app/Dominio` and by
`tests/Unit/Arquitectura/DominioAisladoTest.php`, which must stay empty and green.

Do **not** propose repository patterns, DTO layers, hexagonal ports or a clean
architecture rewrite as part of an unrelated change. If a structural change is
needed, it is its own task with its own branch.

## Documentation and work flow

One source per question, never two that can disagree:

| Question | Document |
|---|---|
| What did we decide and why? | `docs/adr/` |
| What is true in the business? | `docs/dominio/` |
| What do we build and how is it accepted? | `docs/prd/<domain>.md` |
| In what order and in what state? | `docs/backlog/<domain>.md` |
| What happened in this session? | `odd/tasks/<slice>.md` |

- `docs/product-backlog.md` is the roadmap (epics and order). The working board
  lives per domain in `docs/backlog/`.
- The order is **PRD → backlog → ADR in situ**. The PRD is the requirements
  intake; the backlog derives from it; the ADR records a decision when the slice
  needs one, not as a prior phase. A slice with no new decision needs no ADR.
- One PRD per domain, not per slice. The PRD links to `docs/dominio/` and the
  ADRs; it never copies their rules.
- Board states are `por_hacer`, `en_curso`, `terminado`. **One `en_curso` per
  domain**: a domain with a slice in progress is closed to another session.
  Different domains may run in parallel.
- The state changes in the **same commit** as the work it describes.
- A slice enters `en_curso` only with its PRD acceptance criteria, the `INV-*`
  it covers, a task file carrying the context pack, and its dependencies
  resolved.
- The task file starts with `Leer` / `No leer` / `Decisiones` / `Estado` /
  `Handoff`. Read only the listed paths: the pack exists to stop each session
  from re-reading the whole repo.
- **Do not open an ADR or PRD the task file does not name.** To choose one, scan
  `docs/adr/README.md` (one line per decision) or the PRD status table; open one,
  not the whole set. A PRD in `borrador` is read only when its domain enters DoR.
- Scope is written before implementing. A new business rule discovered in code
  goes to `docs/dominio/` in the same commit, not to a comment.
- An ADR is for a durable decision with alternatives: money, schema,
  concurrency, security or module boundaries. Process lives here in `AGENTS.md`,
  requirements in the PRD, business truth in `docs/dominio/`. No ADR for a slice
  that takes no new decision.
- Diagrams only where they add information: ER in `docs/esquema.md`, state diagrams in
  `docs/dominio` when an entity has more than three states, sequence only if a
  multi-actor flow is ambiguous in text. No class, activity, process or use-case
  diagrams: the code and the text case are the source.

## Filament

- One resource per entity; policies generated/updated with Shield.
- Table columns and form fields must be explicitly typed (`TextInput`,
  `Select`, `DatePicker`), not magic strings.
- Use `->required()`, `->maxLength()`, `->numeric()` and domain rules in the
  schema, not only in the model.
- Money inputs use `numeric()` with `step('0.01')` and are stored as decimal.
- Do not add inline JavaScript. Use Filament actions and Alpine only when
  Filament has no built-in.

## Database

- Table names: plural, snake_case, Spanish (`prestamos`, `cuota_individual`).
- Foreign keys: `<singular>_id`, with `constrained()` and an explicit
  `onDelete` policy. `onDelete('cascade')` is not a policy: prefer
  `restrict`.
- Add an index for every column used in a `where` or `orderBy` on a list screen.
- Prefer `decimal(12,2)` for money, `date` for dates, `boolean` with default.
- An exclusive relationship between two nullable FKs is enforced with a `CHECK`
  constraint, not only in the service.
- A projection is a view: if a value is `SUM()` of another table, do not store
  it in a table of its own.
- Seeders and factories must not contain real personal data.

## Testing

- New behavior gets a Pest test. Bug fixes get a regression test that fails
  before the fix.
- Feature tests use `RefreshDatabase`.
- Never call external services (OpenAI, mail, payment) in tests; fake or mock
  them.
- A test that asserts nothing is not a test.

## Security

- Authorization on every route and resource, not only on the menu.
- File uploads: validate MIME type and size, store under `storage/app`, serve
  through a controller, never directly from `public/`.
- CORS origins come from `FRONTEND_URLS`; do not add `*`.
- Escape output; never build SQL, shell commands or file paths from request data.
- Rate-limit login and any endpoint that costs money or calls an external API.

## Git

- Branch model: `main` is the release branch and stays frozen until the product
  is finished. `desarrollo` is the integration branch. Work happens on short
  feature branches created from `desarrollo` and merged back into it.
- Never commit directly to `main`. Never merge a feature branch into `main`.
- Branch names: `feat/<short-name>`, `fix/<short-name>`, `test/<short-name>`,
  `chore/<short-name>`. Keep them under about three words.
- Conventional commits: `feat(scope): ...`, `fix(scope): ...`, `test(scope): ...`,
  `refactor(scope): ...`, `docs(scope): ...`, `chore(scope): ...`.
- Commit messages are written in Spanish, in imperative, short subject
  (for example `fix(pagos): evitar doble asiento al revertir una cuota`).
  Scope and type stay in English. No AI attribution trailers.
- One logical change per commit. Tests ship with the code they cover.
- Never commit `vendor/`, `node_modules/`, `.codegraph/`, `public/build/`, `.env`.
- Do not upgrade dependencies inside a feature commit.
- Do not let a feature branch grow past the feature it was created for. If the
  scope changes, open a new branch instead of extending the current one.

## Out of scope for this phase

- Rewriting the app architecture.
- Changing Docker/Podman configuration of the project.
- Renaming existing tables or models without a migration plan. The clean-schema
  baseline in `docs/esquema.md` is the authorized exception.
- Cosmetic refactors of files not touched by the task.
