# Installation

How to get a checkout running. To start a new product from the template, follow [getting-started.md](getting-started.md) first; it covers the fresh git history, the rename, and the infrastructure choices.

## Requirements

| Tool     | Version                                                            | Check                |
| -------- | ------------------------------------------------------------------ | -------------------- |
| PHP      | 8.4 or newer, with the extension for your database                 | `php -v`             |
| Composer | 2                                                                  | `composer --version` |
| Node.js  | 22 (the version CI and Docker use), with npm                       | `node -v`            |
| Database | SQLite by default; any other Laravel-supported database also works | `php -m`             |

## Quick install

Starting a new product? First [choose between one organization and tenants](getting-started.md#3-choose-one-organization-or-a-provider-with-tenants), because the first migration depends on it.

```bash
composer setup
composer dev
```

`composer setup` runs these steps in order:

1. Installs the Composer dependencies.
2. Copies `.env.example` to `.env` if `.env` does not exist.
3. Generates `APP_KEY`.
4. Runs the migrations, creating `database/database.sqlite` if it is missing.
5. Installs the npm dependencies.
6. Enables the pre-commit format check.
7. Builds the frontend.

Run it once per checkout. Step 3 always writes a new `APP_KEY`, which logs everyone out and makes stored two-factor secrets unreadable. After pulling changes, run only what you need: `composer install`, `npm install`, `php artisan migrate`.

`composer dev` starts the HTTP server, a queue listener, Vite, and log output when the platform supports it. `php artisan dev:list` shows the processes for your machine. Open the URL it prints, by default <http://localhost:8000>.

## Manual setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run hooks:install
npm run build
```

Then start the server and Vite in separate terminals:

```bash
php artisan serve
npm run dev
```

## Laravel Herd and other local servers

When Herd (or a similar tool) already serves the directory, do not run `php artisan serve`:

1. Set `APP_URL` in `.env` to the site URL, for example `https://my-product.test`. Every absolute URL, including the links in emails, is built from it.
2. Run `npm run dev` for assets.
3. Run `php artisan queue:listen` when you work on queued jobs.

## Check that it works

1. `php artisan migrate:status` lists every migration as `Ran`.
2. The home page loads, and `/up` returns 200.
3. Register at `/register`. You land on the email verification page.
4. Open the verification link. With the default `log` mailer the email is written to `storage/logs`; locally you can read it at `/log-viewer`.
5. The dashboard opens.
6. `composer test` passes.

The template ships no seeded user, so registering is the way in. With tenants there is no registration, and the first way in is `php artisan identity:superadmin`. To manage users as well, [make yourself a superadmin](roles-and-tenants.md#make-the-first-superadmin). The "Continue with Google" button appears only after you [set up Google login](authentication.md#set-up-google-login).

## Use another database

Set the connection in `.env`, then migrate:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=my_product
DB_USERNAME=my_product
DB_PASSWORD=
```

```bash
php artisan config:clear
php artisan migrate
```

The cache, session, and queue also use the database by default. Tests always run on in-memory SQLite (`phpunit.xml`), whatever `.env` says.

## Docker

The repository ships a production-style image: FrankenPHP (Caddy + PHP 8.4) in classic mode, running as `www-data` on port 8080. Herd or `composer dev` stays the development loop. Use Docker to run or deploy the built app.

```bash
APP_KEY=$(php artisan key:generate --show) docker compose up -d --build
```

`compose.yaml` starts these services:

- `migrate` runs once.
- `app` serves <http://localhost:8080>, with a healthcheck on `/up`.
- `queue` runs `queue:work`.
- `scheduler` runs `schedule:work`, for the cleanup tasks in `routes/console.php`.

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

`APP_ENV` is `production`, so `APP_URL` must match the host the browser uses. The built assets do not contain that host, so changing it needs no new image. To change the port, `APP_URL`, mail, or anything else locally, add a `compose.override.yaml`. In real deployments, set `APP_KEY` and the other secrets in the platform's environment. Set `TRUSTED_PROXIES` when TLS terminates upstream.

The checklist for a real launch is in [getting-started.md](getting-started.md#9-before-production).

## Troubleshooting

| Symptom                                                | Cause and fix                                                                                                                         |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| "Unable to locate file in Vite manifest"               | Assets are not built. Run `npm run dev` or `npm run build`                                                                            |
| TypeScript: `Property 'form' does not exist`           | Wayfinder ran without form variants. Run `php artisan wayfinder:generate --with-form`                                                 |
| Imports from `@/routes` or `@/actions` cannot be found | That output is generated and not in git. Run the same command                                                                         |
| Every request returns HTTP 400                         | The host does not match `APP_URL`, and `APP_ENV` is not `local`. Correct `APP_URL`, then `php artisan config:clear`                   |
| No "Continue with Google" button                       | Its credentials are not set, or the config is cached; see [Set up Google login](authentication.md#set-up-google-login)                |
| Email links point at the wrong host                    | `APP_URL` is wrong; it pins every absolute URL                                                                                        |
| `/dashboard` redirects to `/email/verify`              | The account is not verified. Open the link from the log                                                                               |
| `Class "Modules\…" not found`                          | The autoloader is stale. Run `composer dump-autoload`                                                                                 |
| `cURL error 60` in the log                             | PHP finds no CA certificates. Set `curl.cainfo` and `openssl.cafile` in the `php.ini` that `php --ini` shows, then restart the server |
| A change in `.env` has no effect                       | The config is cached. Run `php artisan config:clear`                                                                                  |
| Queued jobs never run                                  | No worker is running. Use `composer dev` or `php artisan queue:listen`                                                                |
| `/log-viewer` returns 403                              | It only opens when `APP_ENV=local`; see the `viewLogViewer` gate in `AppServiceProvider`                                              |
| `migrate:fresh` refuses to run                         | `APP_ENV=production` blocks destructive database commands                                                                             |
| A commit is rejected by the pre-commit hook            | A staged file is not formatted. Run `npm run check:fix`, then stage it again                                                          |
