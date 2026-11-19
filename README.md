# Laravel React Starter Kit

A Laravel 13 application with an Inertia v3 + React 19 frontend, organized as a modular monolith. Authentication and account settings live in `modules/Identity`; the host application stays a thin composition root.

Full documentation: [docs/README.md](docs/README.md).

## Stack

| Layer    | Technology                                                           |
| -------- | -------------------------------------------------------------------- |
| Backend  | PHP 8.4+, Laravel 13, Laravel Fortify, Laravel Socialite, Log Viewer |
| Frontend | React 19, TypeScript, Inertia v3                                     |
| Styling  | Tailwind CSS 4, Radix UI, Sonner                                     |
| Build    | Vite+ (`vp`), Laravel Wayfinder                                      |
| Quality  | Pest 5, PHPStan/Larastan level 7, Laravel Pint                       |

## Requirements

- PHP 8.4 or newer (CI uses 8.4)
- Composer 2
- Node.js 22 and npm
- SQLite (default) or another Laravel-supported database

## Getting started

Starting a real product? Follow [docs/getting-started.md](docs/getting-started.md) once — it covers renaming the app, choosing between one organization and tenants, auth defaults, and infrastructure choices.

On a fresh checkout, let the setup script install dependencies, create `.env`, generate the key, migrate, and build the frontend:

```bash
composer setup
composer dev
```

`composer setup` creates `database/database.sqlite` if it is missing.

`composer dev` starts the development processes: the HTTP server, Vite, a queue listener, and logs when the platform supports them. Open the URL it prints, by default <http://localhost:8000>.

Run `composer setup` once per checkout: it always writes a new `APP_KEY`. For the manual steps, Laravel Herd, another database, and troubleshooting, see [docs/installation.md](docs/installation.md).

## Docker

The repository ships a production-style image (FrankenPHP, PHP 8.4) with web, queue, and scheduler services on <http://localhost:8080>:

```bash
APP_KEY=$(php artisan key:generate --show) docker compose up -d --build
```

Services, the Postgres and Redis overlay, and configuration are described in [docs/installation.md](docs/installation.md#docker).

## Authentication

Fortify provides registration, login, email verification, password reset, password confirmation, and two-factor authentication with recovery codes. Login with Google is on by default and appears once `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` are set. Passkeys are implemented but off by default; uncomment `Features::passkeys()` in `config/fortify.php` to enable them. The settings area supports profile updates, password changes, and appearance preferences.

Flows, routes, security defaults, and common changes such as setting up Google login or closing registration are in [docs/authentication.md](docs/authentication.md).

## Roles and tenants

The template fits two kinds of products. By default, one organization uses it. With `tenants => true` in `config/access.php`, you are the provider, and each customer is a tenant with its own users, admin, and data. Choose before the first migration.

Roles and their permissions are defined in `config/access.php` and checked with Laravel's `can`. Superadmins stand above every role. They manage users at `/users`, create tenants at `/tenants`, and invite people by email. `php artisan identity:superadmin you@example.com` makes the first one. See [docs/roles-and-tenants.md](docs/roles-and-tenants.md).

## Log Viewer

[`opcodesio/log-viewer`](https://github.com/opcodesio/log-viewer) is available at `/log-viewer` in the `local` environment to browse, search, and download files in `storage/logs`. Assets are served directly from `vendor/` (do not run `log-viewer:publish`).

Configuration lives in `config/log-viewer.php`. Every other environment, including staging, returns `403`: the `viewLogViewer` gate in `AppServiceProvider` only allows `local`. Extend that gate to grant access to specific users, or disable the viewer with `LOG_VIEWER_ENABLED=false`.

## Architecture

One deployable Laravel application with explicit module boundaries:

```text
app/                      Host glue: base controller, middleware, service provider
modules/Identity/         Users, auth, Google login, 2FA, passkeys (off by default), profile and security settings
modules/Billing/          Invoices; reference module consuming Identity\Contracts\UserDirectory
bootstrap/providers.php   Registers host and module service providers
routes/web.php            Host routes (home, dashboard)
resources/js/             React pages, layouts, components, generated Wayfinder code
tests/                    Host feature/unit tests and architecture tests
docs/                     Installation, authentication, architecture, best practices
.ai/rules/                Path-scoped rules for AI agents
```

Boundary rules:

- Module code never imports `App\`.
- Modules use each other only through `Modules\<Name>\Contracts`.
- No Eloquent relationships across modules: store the foreign ID and fetch through a contract.
- `tests/Arch/ModuleBoundariesTest.php` enforces these rules for every directory under `modules/`.

See [docs/architecture/modules.md](docs/architecture/modules.md) for the full layout and the new-module checklist. Agent instructions live in [.ai/rules/modular-monolith.md](.ai/rules/modular-monolith.md), indexed by `.ai/rules/index.md`; `AGENTS.md` points agents there.

`main` ships no demo code. For a worked cross-module example (a `Billing` module reading users through an Identity contract), see the `example/billing` branch: `git diff main origin/example/billing`.

`example/billing` must stay exactly one commit ahead of `main` and never merges into it. After every change to `main`, rebase it and force-push:

```bash
git switch example/billing
git rebase main
git push --force-with-lease origin example/billing
```

CI runs on every push to `example/**`, so a red build means the example no longer fits `main`.

### Adding a feature

- Cross-cutting glue stays in the host: controllers under `app/Http/Controllers`, routes in `routes/web.php`, pages in `resources/js/pages/<area>/`, tests in `tests/Feature/`.
- A bounded context with its own data, routes, and UI becomes a module under `modules/<Name>/`. Scaffold it with `php artisan make:module <Name>`; the command creates the module, registers its provider, and adds the PSR-4 mappings.
- Keep controllers, requests, actions, routes, migrations, and tests inside the owning module.
- Reach another module only through its `Contracts`, defined when the first consumer needs them: `php artisan make:contract <Module> <Name>` (add `--dto=<Name>` for a readonly DTO). Do not predefine contracts.
- Regenerate Wayfinder after moving controllers (`php artisan wayfinder:generate --with-form`); the Vite plugin also regenerates during builds.

## Common commands

| Command                 | Description                                         |
| ----------------------- | --------------------------------------------------- |
| `composer setup`        | Install dependencies, create `.env`, migrate, build |
| `composer dev`          | Start the development processes                     |
| `composer lint`         | Fix PHP style with Pint                             |
| `composer lint:check`   | Check PHP style                                     |
| `composer types:check`  | Run PHPStan                                         |
| `composer test`         | Pint check, PHPStan, and Pest                       |
| `composer ci:check`     | Frontend check and types, then `composer test`      |
| `npm run dev`           | Start Vite                                          |
| `npm run build`         | Production client build                             |
| `npm run build:ssr`     | Client and SSR builds                               |
| `npm run types:check`   | TypeScript type check                               |
| `npm run check`         | Frontend format/lint check                          |
| `npm run check:fix`     | Apply frontend fixes                                |
| `npm run hooks:install` | Enable the pre-commit format check in this clone    |

### Tests

```bash
php artisan test --compact
php artisan test --compact tests/Feature/DashboardTest.php
php artisan test --compact --filter=testName
```

Module tests are discovered automatically: the `Modules` suite in `phpunit.xml` scans `modules`, and `tests/Pest.php` binds `Tests\TestCase` to `../modules/*/tests`. Architecture tests live under `tests/Arch`.

## License

MIT
