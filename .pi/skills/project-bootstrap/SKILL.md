---
name: project-bootstrap
description: 'ACTIVATE when the user wants to start a new product from this modular-monolith template: resetting a cloned copy into a clean project, removing the template git history, choosing between one organization and tenants, renaming the app (composer name, APP_NAME, APP_URL, README), reviewing auth defaults, removing placeholder files, or choosing infrastructure before first run. Use when the user says "clean", "setup new project", "clone", "rename project", "bootstrap", or references docs/getting-started.md. Do NOT use for everyday feature work, adding modules, or auth/UI changes.'
license: MIT
---

# Project Bootstrap (Clean New Project from Template)

Turn a clone of this template into a fresh product repository. The canonical guide is `docs/getting-started.md` at the project root; this skill is the condensed, step-by-step checklist.

## 1. Own the code

Start from a clean checkout of `main` (or GitHub's **Use this template**) and a fresh git history:

```bash
git clone --depth 1 https://github.com/InYrDim/modular-monolith-laravel.git my-product
cd my-product
rm -rf .git
git init && git add -A && git commit -m "chore: initial commit from template"
```

Never `cp -r` an existing checkout: it carries over `.env` and its `APP_KEY`, `vendor/`, `node_modules/`, and the SQLite database. `composer setup` creates a fresh `.env` and key.

Keep the original history only if the template's commits are wanted; a fresh history makes `git blame` and migrations easier to reason about.

## 2. Rename

- `composer.json` → `"name": "your-vendor/your-product"`
- `.env` and `.env.example` → `APP_NAME`, `APP_URL` (Herd: `https://<directory>.test`)
- `README.md` → describe the product, not the starter kit
- Herd creates the site from the directory name; rename the directory before adding the site

## 3. Choose the shape

Ask the user, and wait for the answer: **"Does one organization use this product (single), or are you a provider with several customers who each get their own users and data (provider and tenants)?"** Do not guess, and do not run `composer setup` or `php artisan migrate` before you know: the first migration reads the choice.

- **Single:** leave `tenants` on `false` in `config/access.php`.
- **Provider and tenants:** set `tenants` to `true` in that file and uncomment `admin`. Nothing else changes. Registration is closed, and every module separates its data as described in `docs/roles-and-tenants.md`.

Done when `config/access.php` matches the answer.

## 4. Review auth defaults and roles

`config/fortify.php` enables registration, password reset, email verification, and two-factor authentication. Login with Google is on by default but hidden until its credentials are set. Passkeys are implemented but off by default. Disable what the product does not allow — `Features::registration()` for invite-only products. Keep `emailVerification` and `twoFactorAuthentication` unless there is a reason not to.

Ask the user whether the product wants Google login. If yes, follow "Set up Google login" in `docs/authentication.md`; the user creates the credentials and writes them to `.env`. If no, follow "Switch Google login off" there.

Pages import the routes of the Fortify features, so switching one on or off also means editing pages and tests. Follow "Common changes" in `docs/authentication.md`.

For one organization, ask the user who may manage other users. Only superadmins can by default; if a role should do it too, uncomment `admin` in `config/access.php`. With tenants, the `admin` of each tenant does. See `docs/roles-and-tenants.md`.

## 5. Remove remaining placeholders

- `resources/js/pages/welcome.tsx` — marketing placeholder; replace with the landing page, or delete it and the `home` route and change the links to `home()` in `resources/js/pages/error.tsx` and `resources/js/layouts/auth/`
- `app/Http/Middleware/HandleAppearance.php` — light/dark mode plumbing; keep only if the product supports it
- `tests/Arch/*` — keep all of it; the boundary tests are the architecture

## 6. Agent tooling — keep, do not delete

- `.ai/rules/` — project rules (source of truth for agents)
- `.agents/` — shared skills, including `security-audit`
- `.claude/` — Claude Code skills
- `.pi/` — skills for the pi harness
- `AGENTS.md` and `CLAUDE.md` — agent instructions

The skill directories are duplicated per tool on purpose. Update them together when a skill changes.

## 7. Decide infrastructure now

| Concern  | Default in template | Decide before launch                           |
| -------- | ------------------- | ---------------------------------------------- |
| Database | SQLite              | Postgres or MySQL, and a migration plan        |
| Cache    | `database`          | Redis if more than one app server              |
| Session  | `database`          | Redis for horizontal scaling                   |
| Queue    | `database`          | Redis; run a worker and a scheduler            |
| Mail     | `log`               | A real provider with a verified sending domain |

## 8. First run

```bash
composer setup   # installs, creates .env, migrates, builds assets
composer dev     # server, queue, logs, Vite
```

The first `migrate` creates `database/database.sqlite` if it does not exist.

Then the user makes themselves the first superadmin with `php artisan identity:superadmin <email>`, and opens the link it prints. With tenants, they create the first tenant on the page that follows.

## 9. Before production

- `APP_ENV=production`, `APP_DEBUG=false`, `php artisan optimize` in the deploy step
- `APP_URL` set to the real public origin
- `SESSION_SECURE_COOKIE=true`, plus `SESSION_DOMAIN` and `SESSION_SAME_SITE` if crossing subdomains
- `TRUSTED_PROXIES` for upstream TLS termination and per-visitor rate limits; never `*` on an internet-reachable host
- Google login: production callback address registered, credentials set, one real login tried
- Queue worker and scheduler running
- Real mail transport, verified domain, test send
- Backups for the database and `storage/`
- Error tracking and log retention
- Two superadmins made, both with two-factor authentication

Smoke-check after the first deploy:

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://example.com/up                        # 200
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: evil.test' https://example.com/up   # 400
```

A 200 on the second line means host trust is not in effect. A 400 on the first line means `APP_URL` does not match the host the load balancer sends.

## Worked example

`main` ships no demo code. The `example/billing` branch is `main` plus one commit with a `Billing` module that reads users through an Identity contract. Point the user to `git diff main origin/example/billing` for reference; never merge or cherry-pick it into a product. If a checkout was made from `example/billing` by mistake, start again from `main` instead of deleting the example by hand.
