---
name: modular-monolith-guide
description: "Guide to this Laravel modular-monolith template: installation, authentication, architecture, and conventions. Use when installing, running, or repairing the project; when changing login, registration, Google or other social login, 2FA, passkeys, the User model, or route protection; when working with roles, permissions, superadmins, invitations, or tenants; when deciding where code belongs, adding a module, or letting one module use another; when adding a page, controller, migration, or test; or when the user asks how this template works. For the one-time reset and rename of a new product, use project-bootstrap."
license: MIT
---

# Modular monolith guide

The docs are the source of truth; this skill routes to them and lists what the code does not show. Read the page for your task before editing, plus every rule file that `.ai/rules/index.md` maps to the paths you will change.

| Task                                                 | Read                           |
| ---------------------------------------------------- | ------------------------------ |
| Install, run, Docker, setup errors                   | `docs/installation.md`         |
| Login, registration, social login, 2FA, passkeys, user fields | `docs/authentication.md`       |
| Roles, permissions, superadmins, invitations, tenants, protecting a page | `docs/roles-and-tenants.md` |
| Module layout, boundaries, contracts, events         | `docs/architecture/modules.md` |
| Controllers, models, pages, tests                    | `docs/best-practices.md`       |
| New product from the template                        | `project-bootstrap` skill      |
| Feature that needs a spec and approval               | `ai-sdlc` skill                |

For framework detail, add the domain skill: `fortify-development`, `inertia-react-development`, `wayfinder-development`, `laravel-best-practices`, `testing-best-practices`.

## Gotchas

- **`composer setup` is for a fresh checkout.** Each run writes a new `APP_KEY`, which ends all sessions and makes stored 2FA secrets unreadable. On an existing checkout run only the step you need.
- **Wayfinder needs `--with-form`.** Pages call `.form()`; `php artisan wayfinder:generate` without the flag removes it and the type check fails.
- **A disabled Fortify feature has no Wayfinder functions.** Edit the pages that import its routes in the same change. Pass URLs of optional routes as props, as `passkeyRoutes()` does in `IdentityServiceProvider`.
- **`APP_URL` is enforced.** It pins every absolute URL, and outside `local` a request for another host gets HTTP 400.
- **Password rules differ per environment.** Production is strict and checks breaches; everywhere else the minimum is 8 characters. Test the strict policy explicitly when it matters.
- **Models are strict outside production.** Lazy loading, a column missing from `select()`, and an attribute that is not fillable throw an exception. Fix the query or the model; production ignores these mistakes, so a test must catch them.
- **`auth.user` reaches the browser.** The whole model is shared on every page except `#[Hidden]` attributes.
- **`users.password` can be null.** Accounts created through Google have no password. Check `$user->hasPassword()` before asking for one, and protect sensitive actions with `RequirePassword`, which those users can pass with Google.
- **A verified email changes only after a link is opened.** The new address waits in `users.pending_email`. Change an email with the `ChangeEmail` action, never by writing to `email`, and keep `login-methods` in `config/fortify.php`: both keep two-factor authentication off addresses that nobody has proven.
- **Google login is on but hidden without credentials.** An absent button is not a bug. `modules/Identity/config/identity.php` lists the enabled providers.
- **Module listeners and commands are not discovered.** Register them in the module provider; a forgotten listener fails silently.
- **A superadmin still goes through policies.** They have every permission in `config/access.php`, and nothing else: there is no `Gate::before`. A permission missing from that file is refused for them too.
- **A user can exist without a role.** They reach their own settings only. Every other private route needs the `tenant` middleware.
- **`tenants` in `config/access.php` decides the shape.** Read it before you add a table. With `true`, each table of a business module needs `tenant_id` and each model `BelongsToTenant`, and raw queries, `unique` and `exists` rules, cache keys, and file paths need the tenant by hand. Never flip it on a product with real data.
- **`BelongsToTenant` throws without a current tenant.** That is on purpose, and happens in scheduled commands, seeders, and tests without `$this->workIn($tenant)`. Do not remove the scope.
- **No API or seeded user exists.** Each is a design decision to raise with the user first. `php artisan identity:superadmin <email>` gives the first way in.

## Recipes

### Add a feature

1. Choose the home with "Before writing code" in `docs/best-practices.md`. Done when you can name the module, or the reason it belongs in the host.
2. For a new module run `php artisan make:module <Name>`. Done when the provider is listed in `bootstrap/providers.php`.
3. Build in this order: migration, model and factory (with the tenant, if the product has tenants), Form Request, controller, permission in `config/access.php` if not every role may do it, route, `php artisan wayfinder:generate --with-form`, page in `resources/js/pages/<area>/`.
4. Write feature tests for success, guest access, forbidden access, a record of another tenant, and invalid input. Done when each one that applies has a test.
5. Run the checks below.

### Use data from another module

1. Run `php artisan make:contract <OwningModule> <Name> --dto=<Dto>` in the same change as the consumer.
2. Declare only the methods the consumer calls. Take a list of IDs and return DTOs keyed by ID.
3. Implement it in the owning module and bind it in that provider's `register()`.
4. Store the foreign ID in the consumer, and render the case where the record is gone.
5. Compare with the worked example: `git diff main...origin/example/billing`. Done when `php artisan test --compact tests/Arch` passes.

### Change authentication

Follow the matching recipe under "Common changes" in `docs/authentication.md`, then run `php artisan test --compact modules/Identity/tests` and `npm run types:check`.

## Checks

Finish with `composer ci:check` and `npm run build`; both must exit 0. If the change makes a page in `docs/` wrong, update that page in the same change.
