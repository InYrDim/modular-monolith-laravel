# Laravel React Starter Kit

A Laravel 13 application with an Inertia v3 + React 19 frontend, organized as a modular monolith. Authentication and account settings live in `modules/Identity`; the host application stays a thin composition root.

## Stack

| Layer    | Technology                                        |
| -------- | ------------------------------------------------- |
| Backend  | PHP 8.4+, Laravel 13, Laravel Fortify, Log Viewer |
| Frontend | React 19, TypeScript, Inertia v3                  |
| Styling  | Tailwind CSS 4, Radix UI, Sonner                  |
| Build    | Vite+ (`vp`), Laravel Wayfinder                   |
| Quality  | Pest 5, PHPStan/Larastan level 7, Laravel Pint    |

## Requirements

- PHP 8.4 or newer (CI uses 8.4)
- Composer 2
- Node.js 22 and npm
- SQLite (default) or another Laravel-supported database

## Getting started

Starting a real product? Follow [docs/getting-started.md](docs/getting-started.md) once — it covers renaming the app, auth defaults, and infrastructure choices.

On a fresh checkout, let the setup script install dependencies, create `.env`, generate the key, migrate, and build the frontend:

```bash
composer setup
composer dev
```

`composer setup` creates `database/database.sqlite` if it is missing.

`composer dev` starts the development processes: the HTTP server, Vite, a queue listener, and logs when the platform supports them. Open the URL it prints, by default <http://localhost:8000>.

### Manual setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

Then start the server and Vite in separate terminals:

```bash
php artisan serve
npm run dev
```

If Laravel Herd serves the project, use the Herd site URL for this directory (for example `https://<directory>.test`) instead of `php artisan serve`, and run `npm run dev` for assets.

## Docker

The repository ships a production-style image: FrankenPHP (Caddy + PHP 8.4) in classic mode, running as `www-data` on port 8080. Herd or `composer dev` stays the development loop. Use Docker to run or deploy the built app.

```bash
APP_KEY=$(php artisan key:generate --show) docker compose up -d --build
```

`compose.yaml` starts these services:

- `migrate` runs once.
- `app` serves <http://localhost:8080>, with a healthcheck on `/up`.
- `queue` runs `queue:work`.
- `scheduler` runs `schedule:work`.

By default the stack uses SQLite, stored in the `storage` volume. To switch to Postgres and Redis, add the overlay:

```bash
docker compose -f compose.yaml -f compose.postgres.yaml up -d --build
```

| File                     | Purpose                                                                                                 |
| ------------------------ | ------------------------------------------------------------------------------------------------------- |
| `Dockerfile`             | Multi-stage build: Composer deps, then Vite (with PHP, for Wayfinder), then the slim `production` stage |
| `docker/entrypoint.sh`   | Creates storage dirs and the SQLite file, then runs `php artisan optimize` at start (never at build)    |
| `docker/php/php.ini`     | Production PHP overrides (OPcache without timestamp checks, so redeploy to change code)                 |
| `docker/healthcheck.php` | Hits `/up` with the `APP_URL` host, because `trustHosts()` rejects any other host outside `local`       |
| `compose.postgres.yaml`  | Postgres 18 and Redis 8 for the database, cache, session, and queue (local credentials only)            |

`APP_ENV` is `production`, so `APP_URL` must match the host the browser uses. To change the port, `APP_URL`, mail, or anything else locally, add a `compose.override.yaml`. In real deployments, set `APP_KEY` and the other secrets in the platform's environment. Set `TRUSTED_PROXIES` when TLS terminates upstream.

## Authentication

Fortify provides registration, login, email verification, password reset, password confirmation, and two-factor authentication with recovery codes. Passkeys are implemented but off by default; uncomment `Features::passkeys()` in `config/fortify.php` to enable them. The settings area supports profile updates, password changes, and appearance preferences.

## Log Viewer

[`opcodesio/log-viewer`](https://github.com/opcodesio/log-viewer) is available at `/log-viewer` in the `local` environment to browse, search, and download files in `storage/logs`. Assets are served directly from `vendor/` (do not run `log-viewer:publish`).

Configuration lives in `config/log-viewer.php`. Every other environment, including staging, returns `403`: the `viewLogViewer` gate in `AppServiceProvider` only allows `local`. Extend that gate to grant access to specific users, or disable the viewer with `LOG_VIEWER_ENABLED=false`.

## Architecture

One deployable Laravel application with explicit module boundaries:

```text
app/                      Host glue: base controller, middleware, service provider
modules/Identity/         Users, auth, 2FA, passkeys (off by default), profile and security settings
bootstrap/providers.php   Registers host and module service providers
routes/web.php            Host routes (home, dashboard)
resources/js/             React pages, layouts, components, generated Wayfinder code
tests/                    Host feature/unit tests and architecture tests
docs/architecture/        Module layout and checklists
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
