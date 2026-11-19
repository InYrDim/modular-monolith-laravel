# Modular Monolith

This application is a modular monolith: a single Laravel codebase, one deployment, and one database, with module boundaries enforced by automated tests.

## Modules

| Module     | Responsibility                                                                                                                                                                   | Public contracts                                    |
| ---------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| `Identity` | Authentication (Fortify), users, Google login, two-factor authentication, passkeys (off by default), profile and security settings, roles, permissions, invitations, and tenants | `CurrentTenant`, `BelongsToTenant`, `UserDirectory` |
| `Billing`  | Invoices; reference implementation of a second module (`example/billing` branch only)                                                                                            | None                                                |

Modules expose code to other modules only through their `src/Contracts` namespace. `CurrentTenant` and `BelongsToTenant` keep the data of tenants apart, see [roles-and-tenants.md](../roles-and-tenants.md#separate-the-data-of-a-module). `Billing` uses both, and reads user summaries through `UserDirectory`. It stores only the owning user's id, which makes it the reference for a cross-module read. This branch is the worked example; it never merges into `main`.

## Layout

`modules/<Name>/` owns one bounded context:

| Path                                       | Purpose                                                                                            |
| ------------------------------------------ | -------------------------------------------------------------------------------------------------- |
| `src/`                                     | Module code, PSR-4 namespace `Modules\<Name>`                                                      |
| `src/Contracts/`                           | Public API: interfaces, DTOs, events (only when a real consumer exists)                            |
| `src/Providers/<Name>ServiceProvider.php`  | Registers routes, migrations, bindings, and any module wiring; listed in `bootstrap/providers.php` |
| `database/migrations/`                     | Migrations owned by the module, loaded by the provider                                             |
| `database/factories/`, `database/seeders/` | Module data helpers, PSR-4 under `Modules\<Name>\Database\...`                                     |
| `routes/web.php`                           | Routes loaded inside the `web` middleware group by the provider                                    |
| `tests/`                                   | Module tests, discovered through `phpunit.xml` and `tests/Pest.php`                                |

The host keeps framework glue only:

| Path                                           | Role                                                      |
| ---------------------------------------------- | --------------------------------------------------------- |
| `app/Http/Controllers/Controller.php`          | Empty base controller; modules do not extend it           |
| `app/Http/Middleware/`                         | `HandleAppearance`, `HandleInertiaRequests`               |
| `app/Providers/AppServiceProvider.php`         | Cross-cutting defaults                                    |
| `app/Support/ErrorPage.php`                    | Turns errors into the page `resources/js/pages/error.tsx` |
| `routes/web.php`, `routes/console.php`         | Host routes, console commands, and the cleanup schedule   |
| `database/migrations/`                         | Infrastructure migrations (cache, jobs)                   |
| `database/seeders/DatabaseSeeder.php`          | Calls module seeders                                      |
| `tests/Feature/`, `tests/Unit/`, `tests/Arch/` | Host tests and boundary tests                             |
| `resources/`                                   | Shared Inertia/React frontend (not modularized)           |

## Request lifecycle

1. `bootstrap/app.php` handles the request: trusted hosts, cookies, and the `web` middleware that share appearance and Inertia props.
2. The route comes from the host (`routes/web.php`), from a module (`modules/<Name>/routes/web.php`, loaded by its provider), or from Fortify.
3. The module's controller validates through a Form Request, works with its own models, and reads other modules through their contracts.
4. `Inertia::render('<area>/<page>')` picks `resources/js/pages/<area>/<page>.tsx`, and `resources/js/app.tsx` picks the layout from that name.
5. An error on the way (403, 404, 419, 429, 500, 503) ends in `ErrorPage`, see [Host defaults](#host-defaults).

## Host defaults

These apply to every module. They are set in `AppServiceProvider` unless noted.

| Default                                               | Effect                                                                                                                                                                        |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Date::use(CarbonImmutable::class)`                   | Date methods return a new object instead of changing the original                                                                                                             |
| `DB::prohibitDestructiveCommands()` in production     | `migrate:fresh`, `refresh`, `reset`, `rollback`, and `db:wipe` refuse to run                                                                                                  |
| `Model::shouldBeStrict()` outside production          | Lazy loading, reading a column that was not selected, and filling an attribute that is not fillable throw an exception                                                        |
| `ErrorPage` in `app/Support`                          | 403, 404, 419, 429, 500, and 503 show `resources/js/pages/error.tsx`. JSON answers and custom responses stay as they are, and so does the debug page while `APP_DEBUG` is on  |
| `Password::defaults()`                                | One password policy for every form, strict in production                                                                                                                      |
| `URL::forceRootUrl()`, and `https` in production      | Absolute URLs always use `APP_URL`. `wayfinder:generate` runs without it, so frontend URLs are relative                                                                       |
| `authenticateSessions()` in `bootstrap/app.php`       | A new password logs the user out on every other device                                                                                                                        |
| `encrypt` in `config/session.php`                     | Sessions are always encrypted, because they contain addresses that the user visited, such as the link of an invitation                                                        |
| `trustHosts()` in `bootstrap/app.php`                 | Requests for other hosts are rejected outside `local`                                                                                                                         |
| `viewLogViewer` gate                                  | `/log-viewer` opens only in `local`                                                                                                                                           |
| `Markdown::withSecuredEncoding()`                     | Text in a mail that a user typed, such as a name, never becomes a link or other markup                                                                                        |
| `config/access.php`                                   | One organization or tenants, and the roles and permissions of every module. `Identity` turns each permission into a gate, see [roles-and-tenants.md](../roles-and-tenants.md) |
| `tenant` middleware, from `Identity`                  | Users without a role, or outside every tenant, are sent to a page that says what to do. Use it next to `auth` and `verified`                                                  |
| Shared props in `HandleInertiaRequests`               | Every page receives `name`, `auth.user`, `auth.can` (the permissions of the user), and `sidebarOpen`                                                                          |
| Shared props in `ShareIdentityProps`, from `Identity` | Every page receives `canRegister` and `tenancy`: the current tenant and the others to switch to, or `null` without tenants                                                    |

## Dependency rules

1. Module code never depends on the host namespace `App\`.
2. Modules use another module only through `Modules\<Name>\Contracts`, never its models, actions, concerns, HTTP classes, or providers.
3. The host `App\` namespace uses modules only through `Contracts`. Composition-root code outside `App\` (`bootstrap/`, `config/`, `routes/`, `database/seeders/DatabaseSeeder.php`, `tests/`) may reference module classes.
4. No Eloquent relationships across modules: store the foreign ID and fetch through a contract.
5. `Identity` never depends on business modules.
6. Create a contract only when a real consumer exists, in the same change as that consumer (see [Contracts](#contracts)). `CurrentTenant` and `BelongsToTenant` are the one exception: they are ready before the first module, because a product that writes this separation itself leaks data when it makes a mistake.

`tests/Arch/ModuleBoundariesTest.php` enforces rules 1–3 and the Identity rule for every `modules/*` directory. It also asserts that every module provider is registered in `bootstrap/providers.php`, and that a module's `Contracts` do not depend on that module's internals. `tests/Arch/MigrationOwnershipTest.php` keeps domain tables out of the host migrations, and `tests/Arch/FrontendBoundaryTest.php` keeps module pages off other modules' controller actions. The tests are built dynamically, so new modules are covered automatically.

## Contracts

Contracts are consumer-driven. A module exposes nothing until another module needs something from it; define the contract when the first consumer arrives, in the same change as that consumer. A contract written before its consumer is a guess: it is shaped by the producer's tables instead of the consumer's needs, and every speculative method becomes API that is expensive to change. Where a contract is needed, its shape follows the consumer, not the database: declare only the methods the consumer uses and return `Contracts\Dto` objects rather than Eloquent models.

```bash
php artisan make:contract Identity UserDirectory                    # interface only
php artisan make:contract Identity UserDirectory --dto=UserSummary  # plus a readonly DTO
```

The command creates `modules/<Name>/src/Contracts/<Contract>.php` (and `Contracts/Dto/<Dto>.php`) in an existing module and refuses to overwrite an existing contract. `make:module` deliberately has no `--contract` option: a contract created together with an empty module has no consumer and would be shaped by the module's tables instead of a consumer's needs. Implementing the contract, binding it in the module provider, and writing the consumer test stay manual because only the consumer knows the required methods. Once `src/Contracts` exists, `tests/Arch/ModuleBoundariesTest.php` enforces that the contracts do not depend on that module's `Models`, `Actions`, `Http`, `Concerns`, or `Providers`.

When the consumer disappears, remove the contract rather than leaving a public API nobody calls.

## Cross-module events

Use a contract interface when a module only needs to _read_ data, and an event when it must _react_ to something that happened.

- Publish events other modules may listen to under `Modules\<Name>\Contracts\Events`, with a readonly DTO payload in `Contracts\Dto`. Internal events stay in `Modules\<Name>\Events` and other modules must not import them; `tests/Arch/ModuleBoundariesTest.php` enforces that.
- Register listeners explicitly in the consuming module's provider with `Event::listen(...)`. Module listeners are **not** auto-discovered (discovery only scans `app/Listeners`), so a listener in `modules/<Name>/src/Listeners` that is never registered fails silently.
- Queue cross-module side effects with `ShouldQueue`, and use `ShouldQueueAfterCommit` when the event is dispatched inside a database transaction.
- Delivery is at-least-once: listeners must be idempotent and tolerate duplicates, and event order is not guaranteed.
- Event payloads are public API: add fields, never change their meaning; introduce a new event class when the shape must change.
- There is no outbox yet. Add one only if an event must survive a rolled-back transaction.

## Routes, pages, and frontend

- Module routes load inside the `web` group from the module provider, so `HandleAppearance`, `HandleInertiaRequests`, and `AddLinkHeadersForPreloadedAssets` still apply.
- Inertia page names are layout keys in `resources/js/app.tsx` (`auth/`, `settings/`, `welcome`); do not rename them.
- Frontend pages stay in `resources/js/pages/<area>/`, not inside modules. The module generator does not scaffold frontend pages; create `resources/js/pages/<name>/` yourself when the module gets a UI, and never move pages, components, or generated actions into `modules/`.
- A module's pages never import another module's Wayfinder controller actions (`@/actions/Modules/<Other>/*`); call that module's HTTP routes or add a PHP contract instead. `tests/Arch/FrontendBoundaryTest.php` enforces this for every `resources/js/pages/<module>/` directory.
- Wayfinder output is generated: run `php artisan wayfinder:generate --with-form` (or `npm run build`) after moving controllers, then update controller-action imports to follow PHP namespaces.

## Module provider

`make:module` generates a deliberately minimal provider: module migrations and `web` routes. Everything else is registered when the module actually gains that piece — do not scaffold wiring for files that do not exist. `mergeConfigFrom` `require`s its file, so wiring it without a config file throws; unused registrations are dead code the next reader has to reason about.

Add wiring to `modules/<Name>/src/Providers/<Name>ServiceProvider.php` when the module gains the thing:

| Need               | Location                         | Registration                                                                                                                        |
| ------------------ | -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Migrations         | `database/migrations/`           | `loadMigrationsFrom()` — already generated                                                                                          |
| Routes             | `routes/web.php`                 | `Route::middleware('web')->group(...)` — already generated. No `routes/api.php` is generated; see the API note below                |
| Translations       | `lang/`                          | `loadTranslationsFrom($dir, '<name>')`                                                                                              |
| Views              | `resources/views/`               | `loadViewsFrom($dir, '<name>')`                                                                                                     |
| Config             | `config/<name>.php`              | `mergeConfigFrom($path, '<name>')` — create the config file first                                                                   |
| Console commands   | anywhere in the module           | `$this->commands([...])` — module commands are **not** auto-discovered; discovery only scans `app/Console/Commands`                 |
| Event listeners    | `src/Listeners/`                 | `Event::listen(Event::class, Listener::class)` — module listeners are **not** auto-discovered; discovery only scans `app/Listeners` |
| Policies           | `src/Policies/<Model>Policy.php` | None needed if it follows the convention (`Modules\<Name>\Policies\<Model>Policy`); otherwise `Gate::policy(...)`                   |
| Broadcast channels | `src/Channels/`                  | `Broadcast::channel(...)`                                                                                                           |
| Blade components   | `resources/views/components/`    | `Blade::componentNamespace(...)`                                                                                                    |

No API route file is generated, because the host has not decided its API contract. `bootstrap/app.php` does not call `withRouting(api: ...)`, the `api` middleware group has no throttling (`apiLimiter` is unset), there is no versioning or token auth (Sanctum is not installed), and `PreventRequestForgery` only runs in the `web` group — so a session-authenticated `api` route would be CSRF-exposed. If a module needs an API, settle those host-level concerns first (prefix or version such as `/api/v1`, rate limiter, auth guard, CSRF stance, success payload shape), then add `routes/api.php` and register it in the module provider.

## Adding a module

Scaffold the module instead of creating files by hand:

```bash
php artisan make:module Billing
```

The command creates `modules/Billing/{src,database,routes,tests}`, a `BillingServiceProvider` that loads the module migrations and its `web` routes, adds the PSR-4 mappings to `composer.json`, registers the provider in `bootstrap/providers.php`, and runs `composer dump-autoload` (skip that step with `--no-autoload`).

After scaffolding:

1. Put module code under `modules/<Name>/src` with the `Modules\<Name>` namespace.
2. Expose only what other modules need under `src/Contracts` (interfaces, DTOs, events), and bind implementations in the module provider. Create a contract only when a real consumer exists.
3. Own your tables: migrations live in `modules/<Name>/database/migrations`. Never rename an existing migration file.
4. Register what the module gains in its provider — translations, views, config, commands, listeners, policies, channels — following [Module provider](#module-provider). Nothing else is wired by default.
5. Add frontend pages under `resources/js/pages/<name>/`; add a layout rule in `app.tsx` only if the default `AppLayout` is wrong.
6. Run `composer ci:check` (or the focused Pint, PHPStan, Pest, and frontend checks).

Tests are discovered automatically: `phpunit.xml` runs the `Modules` suite from the `modules` directory, and `tests/Pest.php` binds `Tests\TestCase` to `../modules/*/tests`. No registration step is needed for a new module.
