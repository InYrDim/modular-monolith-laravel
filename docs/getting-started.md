# Starting a project from this template

This repository is a modular-monolith template. `main` ships no demo code: no example module, no seeded test user, no placeholder tests. A worked cross-module example lives on the `example/billing` branch (see [Worked example](#worked-example)). Do the steps below once, before product code.

## 1. Own the code

Start from a clean checkout of `main`, not from a copy of a working directory, and start a fresh history:

```bash
git clone --depth 1 https://github.com/InYrDim/modular-monolith-laravel.git my-product
cd my-product
rm -rf .git
git init && git add -A && git commit -m "chore: initial commit from template"
```

GitHub's **Use this template** button does the same in one step. Do not `cp -r` an existing checkout: it copies `.env` (and its `APP_KEY`), `vendor/`, `node_modules/`, and the SQLite database into the new product. `composer setup` creates a fresh `.env` from `.env.example` and generates a new key.

Keep the original history only if you want the template's commits; a fresh history makes `git blame` and migrations easier to reason about.

## 2. Rename

- `composer.json` → `"name": "your-vendor/your-product"`
- `.env` and `.env.example` → `APP_NAME`, `APP_URL` (Herd: `https://<directory>.test`)
- `README.md` → describe your product, not the starter kit
- Herd creates the site from the directory name; rename the directory before adding the site

## 3. Choose one organization, or a provider with tenants

Decide this before `composer setup`, because that runs the first migration, which reads your choice.

- **One organization** uses the product: a company tool, a school, an online shop. This is the default, so change nothing.
- **A provider and tenants:** you run the product for several customers, each with their own users, admin, and data. In `config/access.php`, set `tenants` to `true` and uncomment `admin`.

Not sure? Ask whether two customers may ever see each other's records. [roles-and-tenants.md](roles-and-tenants.md#choose-the-shape) compares the two, and says what modules must do to keep the data of tenants apart.

## 4. Review auth defaults and roles

`config/fortify.php` enables registration, password reset, email verification, and two-factor authentication. Disable what the product does not allow — `Features::registration()` for invite-only products. With tenants, registration is closed without further changes. The pages that import a disabled route must change too; [authentication.md](authentication.md#close-registration) lists the steps. Keep `emailVerification` and `twoFactorAuthentication` unless you have a reason not to.

Login with Google is on by default, but stays hidden until you set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`. [authentication.md](authentication.md#set-up-google-login) explains how to get them, and how to [switch it off](authentication.md#switch-google-login-off) if the product does not want it. Decide before launch: users who sign up through Google have no password to fall back on.

Passkeys are implemented but off by default. To enable them, uncomment `Features::passkeys()` in `config/fortify.php`, run `php artisan wayfinder:generate --with-form`, and update the "by default" tests in `modules/Identity/tests/Feature/Auth/PasskeyTest.php`.

Roles are in `config/access.php`. Everyone who registers becomes `member`, which has no permissions, and only a superadmin can manage users. If others should do that too, uncomment `admin`. [roles-and-tenants.md](roles-and-tenants.md) explains how to add a role or permission.

## 5. Remove remaining placeholders

- `resources/js/pages/welcome.tsx` — marketing placeholder; replace with your landing page, or delete it and the `home` route and change the links to `home()` in `resources/js/pages/error.tsx` and `resources/js/layouts/auth/`
- `app/Http/Middleware/HandleAppearance.php` — light/dark mode plumbing; keep only if the product supports it
- `tests/Arch/*` — keep all of it; the boundary tests are the architecture

## 6. Agent tooling

The template carries per-tool copies of the same skills. Keep every directory your tools read:

- `.ai/rules/` — project rules (the source of truth for agents)
- `.agents/` — shared skills, including `security-audit`
- `.claude/` — Claude Code skills
- `.pi/` — skills for the pi harness
- `AGENTS.md` and `CLAUDE.md` — agent instructions; do not delete them

The skill directories are duplicated per tool on purpose. Update them together when a skill changes (`skills-lock.json` records the installs).

## 7. Decide infrastructure now

| Concern  | Default in template | Decide before launch                           |
| -------- | ------------------- | ---------------------------------------------- |
| Database | SQLite              | Postgres or MySQL, and a migration plan        |
| Cache    | `database`          | Redis if you run more than one app server      |
| Session  | `database`          | Redis for horizontal scaling                   |
| Queue    | `database`          | Redis; run a worker and a scheduler            |
| Mail     | `log`               | A real provider with a verified sending domain |

Deploying with containers? The `Dockerfile` and `compose.yaml` are a general production starting point (FrankenPHP, plus web, queue, and scheduler roles); see [installation.md](installation.md#docker).

## 8. First run

```bash
composer setup   # installs, creates .env, migrates, builds assets
composer dev     # server, queue, logs, Vite
```

The first `migrate` creates `database/database.sqlite` if it does not exist.

Make yourself the first superadmin. For an address without an account the command prints a link; open it to choose a password:

```bash
php artisan identity:superadmin you@example.com
```

With tenants, you land on the list of tenants, where you create the first one.

## 9. Before production

- `APP_ENV=production`, `APP_DEBUG=false`, `php artisan optimize` in the deploy step. The environment name is not cosmetic: `production` is what enables the strict password policy (12+ characters, mixed case, symbols, breach check), the destructive-command guard, and `https` on generated URLs. It also turns strict models off, so a lazy-loaded relationship slows a page down instead of breaking it
- `APP_URL` set to the real public origin. It pins the root of every absolute URL (password reset, email verification, redirects) and `trustHosts()` derives its allowlist from its host. The built frontend does not contain this origin, because Wayfinder URLs are relative, so one build works at any address. Only a path in `APP_URL` (`https://host/sub`) is built in and must be set when the assets are built
- `SESSION_SECURE_COOKIE=true`, plus `SESSION_DOMAIN` and `SESSION_SAME_SITE` if the session has to cross subdomains
- `TRUSTED_PROXIES` set to the load balancer or proxy ranges when TLS terminates upstream, so the application sees the original scheme and the visitor's IP address. Without it, everyone shares the rate limits of one address. Never set it to `*` on an internet-reachable host
- Host trust: `bootstrap/app.php` enables `trustHosts()`, which trusts `APP_URL` and its subdomains. It is inactive while `APP_ENV=local`; in every other environment a wrong `APP_URL` rejects every request with HTTP 400
- Google login: register the production callback address at Google, set its credentials, and log in once with a real account. The tests use a fake and do not prove the connection. Without credentials the button stays hidden
- Queue worker and scheduler running (Supervisor or Laravel Cloud). The scheduler removes expired password reset tokens, and failed jobs and job batches older than 30 days; change the period in `routes/console.php`
- Real mail transport, verified domain, and a test send
- Backups for the database and `storage/`
- Error tracking (Sentry, Flare) and log retention
- Log Viewer (`config/log-viewer.php`): `/log-viewer` returns `403` outside `local`. To use it on a server, extend the `viewLogViewer` gate in `AppServiceProvider` to allow specific users, or set `LOG_VIEWER_ENABLED=false`
- First superadmin: run `php artisan identity:superadmin` on the server for a mailbox you control, invite a second one from `/users` (`/tenants` with tenants), and turn on two-factor authentication for both. The first deployment that adds roles to a product with users makes all of them `member`

Smoke-check the host and URL configuration after the first deploy; neither request needs an account:

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://example.com/up                        # 200
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: evil.test' https://example.com/up   # 400
```

A 200 on the second line means host trust is not in effect — usually because `APP_ENV` is still `local` or `APP_URL` has no host. A 400 on the first line means `APP_URL` does not match the host the load balancer sends.

## 10. What this template deliberately does not include

- **API scaffolding.** No `routes/api.php` and no Sanctum. If a module needs an API, decide the host contract first (version prefix, throttling, guard, CSRF stance) as described in `docs/architecture/modules.md`.
- **Events implementation.** The cross-module event convention is documented, but no module publishes an event, and no outbox exists, until a module needs one.
- **A shared module kernel.** Provider boilerplate is duplicated per module on purpose; revisit at four or five modules.

## Worked example

The `example/billing` branch is `main` plus one commit: a `Billing` module that lists invoices with their owner's name, reading users through an Identity contract (`UserDirectory` returning a `UserSummary` DTO) instead of Identity's models. It shows a consumer-driven contract, its binding in the owning module's provider, and a module page under `resources/js/pages/billing/`.

```bash
git fetch origin example/billing
git diff main origin/example/billing   # the whole example in one diff
```

Read it for reference; never merge it into a product. Template maintainers keep it current by rebasing it onto `main` after every change to `main`, so it stays exactly one commit ahead.
