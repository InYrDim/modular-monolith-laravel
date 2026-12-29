# Best practices

The conventions of this template, with the code that shows each one. General Laravel advice (N+1 queries, caching, queues) is in the `laravel-best-practices` skill, and the module rules are explained in [architecture/modules.md](architecture/modules.md).

## Before writing code

- **Pick the home first.** Glue that serves the whole app goes in the host. A business area with its own data, routes, and pages becomes a module. One endpoint is not a module.
- **Generate instead of copying.** `php artisan make:module <Name>` and `php artisan make:contract <Module> <Name>` also register the provider and the autoloading.
- **Add things when they are used.** No empty contracts, config files, or API routes "for later".
- **Use a branch and a plan.** Larger work follows [sdlc.md](sdlc.md).

## Modules

- Import from another module only through its `Contracts`. If the contract you need does not exist, create it in the same change as the code that uses it.
- Return DTOs from contracts, never Eloquent models. Fetch in bulk (`summaries(array $ids)`), so a list page makes one call instead of one per row.
- Store the foreign ID, without an Eloquent relationship to the other module. Handle an ID whose record is gone.
- Prefix tables with the module name (`billing_invoices`) so ownership is visible in the database. `Identity` is the exception: `users`, `passkeys`, and `social_accounts` keep their conventional names.
- Register listeners and commands in the module provider. They are not discovered, and a missing listener fails silently.

The `example/billing` branch shows all of this in one diff: `git diff main...origin/example/billing`.

## Controllers and validation

- Keep controllers thin: authorize, validate, do the work, respond. `ProfileController` is the reference.
- Module controllers extend nothing. The host base controller is off limits to modules.
- Validate in a Form Request (`ProfileUpdateRequest`) and use only `$request->validated()`.
- Share rules used in several places through a trait, as `PasswordValidationRules` and `ProfileValidationRules` do.
- Move logic to an action class in `src/Actions` when more than one entry point needs it.
- Redirect to a named route after a write, and report the result with a toast:

```php
Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

return to_route('profile.edit');
```

## Models and database

- Configure models with attributes (`#[Fillable]`, `#[Hidden]`, `#[UseFactory]`), a `casts()` method, and a `@property` block. `User` is the reference.
- List fillable columns explicitly.
- Load relationships before you use them on a list: `Invoice::with('lines')->get()`. Outside production, models are strict: lazy loading, a column missing from `select()`, and an attribute missing from `#[Fillable]` throw an exception. Fix the query or the model; do not switch strictness off.
- Never edit a committed migration; add a new one in the module that owns the table. A hook and CI both reject the edit.
- The host only owns infrastructure tables such as `cache` and `jobs`.
- Dates are immutable (`CarbonImmutable`): `$date->addDay()` returns a new object, so use the result.
- Wrap writes that must succeed together in `DB::transaction()`, and dispatch jobs and events after the commit.

## Frontend

- Pages live in `resources/js/pages/<area>/`, never inside `modules/`. The folder name selects the layout in `resources/js/app.tsx`.
- Link and submit with Wayfinder functions instead of typed URLs:

```tsx
import ProfileController from '@/actions/Modules/Identity/Http/Controllers/Settings/ProfileController';

<Form {...ProfileController.update.form()}>…</Form>;
```

- After changing a route or controller, run `php artisan wayfinder:generate --with-form`. The output is generated and not committed.
- Add menu items in `resources/js/hooks/use-main-nav.ts`, with the `permission` they need.
- Look in `resources/js/components` and `components/ui` before writing a component.
- A page title that depends on the props goes in `Page.layout = (props) => ({ title })`, as `auth/accept-invitation.tsx` does. For one that depends on state, use `setLayoutProps` in an effect that returns `resetLayoutProps`; otherwise the title stays on the next page after a form submission.
- Send only the fields the page shows. Map models to arrays in the controller, as `SecurityController` does for passkeys; every prop is readable in the browser.
- Stop a request with `abort(403)` or a policy, and the visitor gets the error page. Its texts are in `resources/js/pages/error.tsx`. It receives no shared props, so it must not read `auth.user`.
- Routes that can be switched off have no Wayfinder function. Pass their URL as a prop, as the login page does for passkeys.

## Security

- Put `auth`, `verified`, and `tenant` on every private route, `can:<permission>` where not every role may enter, and a policy on every record. See [roles-and-tenants.md](roles-and-tenants.md#protect-a-page).
- With tenants, give every table of a business module a `tenant_id` and every model `BelongsToTenant`, and add the tenant yourself to raw queries, `unique` and `exists` rules, cache keys, and file paths. See [what the trait does not cover](roles-and-tenants.md#separate-the-data-of-a-module).
- Check a permission, never the name of a role. Roles differ per product, permissions belong to the code.
- Require password confirmation for destructive or sensitive actions.
- Add new sensitive columns to `#[Hidden]`; the current user is shared with every page.
- Rate limit public forms and anything that sends mail.
- Read `env()` only in `config/` files. Elsewhere it returns `null` once the config is cached.
- Keep secrets out of git, logs, and Inertia props.

## Testing

- Write a feature test for each behavior change, including the failure case: guest, a role without the permission, wrong user, a record of another tenant, invalid input.
- Module tests go in `modules/<Name>/tests/Feature` and are found automatically.
- Use factories, named routes, and `assertInertia` to check the page and its props.
- Keep `tests/Arch` intact. When a boundary test fails, move the code or add a contract.
- PHPStan also analyses `tests/`, so keep test code typed.

## Before opening a PR

```bash
vendor/bin/pint --dirty --format agent
npm run check:fix
composer ci:check
npm run build
```

`composer ci:check` runs what CI runs: the frontend check and types, then Pint, PHPStan level 7, and Pest. If the change affects how the template is installed, how auth works, or a convention on this page, update the docs in the same PR.
