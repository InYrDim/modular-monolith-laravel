# Authentication

Authentication is session-based and built on [Laravel Fortify](https://laravel.com/docs/fortify). Fortify supplies the routes and controllers; `modules/Identity` supplies the rules, the user model, and the settings pages; React supplies the screens.

## Where the code lives

| Concern                                         | Location                                                             |
| ----------------------------------------------- | -------------------------------------------------------------------- |
| Enabled features, home path, limiter names      | `config/fortify.php`                                                 |
| Guard, user provider, password reset expiry     | `config/auth.php`                                                    |
| Fortify actions, Inertia screens, rate limiters | `modules/Identity/src/Providers/IdentityServiceProvider.php`         |
| Create a user, reset a password                 | `modules/Identity/src/Actions/Fortify/`                              |
| Validation rules for profile and password       | `modules/Identity/src/Concerns/`                                     |
| Profile, password, and account deletion         | `modules/Identity/src/Http/Controllers/Settings/`                    |
| User model, factory, migrations                 | `modules/Identity/src/Models/User.php`, `modules/Identity/database/` |
| Password policy, URL pinning                    | `app/Providers/AppServiceProvider.php`                               |
| Screens                                         | `resources/js/pages/auth/`, `resources/js/pages/settings/`           |
| Tests                                           | `modules/Identity/tests/Feature/Auth/`, `.../Feature/Settings/`      |

## Features

| Feature                   | Default | Notes                                                                           |
| ------------------------- | ------- | ------------------------------------------------------------------------------- |
| Registration              | On      | Open to anyone; see [Close registration](#close-registration)                   |
| Password reset            | On      | Links expire after 60 minutes, one email per 60 seconds                         |
| Email verification        | On      | `User` implements `MustVerifyEmail`; changing the email clears the verification |
| Two-factor authentication | On      | TOTP with recovery codes; setup must be confirmed with a code                   |
| Passkeys                  | Off     | Implemented and tested; see [Enable passkeys](#enable-passkeys)                 |

Not included: roles and permissions, social login, API tokens. Design the roles model early if the product needs one. For tokens, settle the API contract first ([architecture/modules.md](architecture/modules.md#module-provider)).

## Flows

**Registration.** `POST /register` runs `CreateNewUser`, logs the user in, and sends the verification email. Routes behind `verified` redirect to `/email/verify` until the link is opened.

**Login.** `POST /login` lowercases the email, then checks the credentials. An account with confirmed two-factor authentication goes to `/two-factor-challenge` and is only logged in after a valid code or recovery code. Everyone else goes to `/dashboard` (`home` in `config/fortify.php`).

**Two-factor setup.** At `/settings/security` the user enables the feature, scans the QR code, and confirms with a code. It is active only after that confirmation.

**Password confirmation.** Sensitive pages ask for the password again and remember the answer for three hours (`AUTH_PASSWORD_TIMEOUT`, in seconds). `/settings/security` and every two-factor endpoint require it.

## Routes

| Method and path                      | Name                                 | Access                          |
| ------------------------------------ | ------------------------------------ | ------------------------------- |
| `GET`, `POST /login`                 | `login`, `login.store`               | Guest                           |
| `POST /logout`                       | `logout`                             | Logged in                       |
| `GET`, `POST /register`              | `register`, `register.store`         | Guest                           |
| `GET`, `POST /forgot-password`       | `password.request`, `password.email` | Guest                           |
| `GET /reset-password/{token}`        | `password.reset`                     | Guest                           |
| `POST /reset-password`               | `password.update`                    | Guest                           |
| `GET /email/verify`                  | `verification.notice`                | Logged in                       |
| `GET /email/verify/{id}/{hash}`      | `verification.verify`                | Logged in, signed URL           |
| `GET`, `POST /two-factor-challenge`  | `two-factor.login`, `.login.store`   | Guest, mid-login                |
| `GET`, `POST /user/confirm-password` | `password.confirm`, `.confirm.store` | Logged in                       |
| `GET`, `PATCH /settings/profile`     | `profile.edit`, `profile.update`     | Logged in                       |
| `DELETE /settings/profile`           | `profile.destroy`                    | Verified, current password      |
| `GET /settings/security`             | `security.edit`                      | Verified, password confirmation |
| `PUT /settings/password`             | `user-password.update`               | Verified, current password      |
| `GET /settings/appearance`           | `appearance.edit`                    | Verified                        |

The two-factor management endpoints live under `/user/two-factor-*`. Run `php artisan route:list` for the complete list.

## Security defaults

**Password policy.** In production: at least 12 characters with mixed case, numbers, and symbols, and not found in a known breach. Every other environment uses Laravel's default minimum of 8 characters. All forms share it through `Password::defaults()` in `AppServiceProvider`.

**Rate limits.**

| Endpoint                                  | Limit                            |
| ----------------------------------------- | -------------------------------- |
| Login                                     | 5 per minute per email and IP    |
| Two-factor challenge                      | 5 per minute per login attempt   |
| Passkeys                                  | 10 per minute per credential, IP |
| Email verification, password confirmation | 6 per minute                     |
| Change password                           | 6 per minute                     |
| Registration, password reset form         | None at the route level          |

Password reset emails are still limited to one per 60 seconds per account. Add a limiter for registration before launching a public product.

**Trusted URLs.** Reset and verification links are always built from `APP_URL`, never from the request's `Host` header, and requests for other hosts are rejected outside `local`. Keep `APP_URL` correct in every environment.

## Protect a route

```php
use Illuminate\Auth\Middleware\RequirePassword;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('reports', ReportController::class)->name('reports.index');

    Route::delete('reports/{report}', [ReportController::class, 'destroy'])
        ->middleware(RequirePassword::class)
        ->name('reports.destroy');
});
```

Middleware only proves who the user is. Whether they may touch this record is a policy: put it at `modules/<Name>/src/Policies/<Model>Policy.php`, where Laravel finds it without registration.

## Read the current user

- PHP: `$request->user()`.
- React: `usePage().props.auth.user`, shared by `HandleInertiaRequests` and typed in `resources/js/types/auth.ts`.

The whole model is shared with the browser except the attributes in `#[Hidden]` on `User`. Add every new sensitive column there.

Other modules do not import `User`. They store `user_id` and read user data through a contract ([architecture/modules.md](architecture/modules.md#contracts)).

## Common changes

After any change to routes or features, run `php artisan wayfinder:generate --with-form`.

### Close registration

1. Comment out `Features::registration()` in `config/fortify.php`.
2. Remove the `register` import and link from `resources/js/pages/auth/login.tsx` and `resources/js/pages/welcome.tsx`, and delete `resources/js/pages/auth/register.tsx`.
3. Remove `Fortify::registerView(...)` from `IdentityServiceProvider`.
4. Run `npm run types:check`.

Step 2 is required: Wayfinder generates nothing for a disabled route, so a leftover import breaks the build. The registration tests skip themselves.

The same applies to the other features. Before disabling one, find the pages that import its routes, for example `grep -rn "@/routes/two-factor" resources/js`. Disabling email verification also means removing `MustVerifyEmail` from `User` and the `verified` middleware from the routes.

### Enable passkeys

1. Uncomment `Features::passkeys([...])` in `config/fortify.php`.
2. Update the "by default" tests in `modules/Identity/tests/Feature/Auth/PasskeyTest.php`.
3. Set `APP_URL` to the exact origin. Passkeys are bound to its host, so changing the domain later invalidates them.
4. Set `PASSKEYS_USER_HANDLE_SECRET` in production. It falls back to `APP_KEY`, which ties passkeys to a key you may need to rotate.

The migration already exists, and the login, password confirmation, and security pages show passkeys once the feature is on.

### Add a field to the user

Example: a phone number.

1. `php artisan make:migration add_phone_to_users_table --path=modules/Identity/database/migrations`
2. `User`: add it to `#[Fillable]` and the `@property` block, and to `#[Hidden]` if it is sensitive.
3. `ProfileValidationRules::profileRules()`: add the rule. Registration and profile update both use it.
4. `CreateNewUser::create()`: pass the value. The profile controller already saves every validated field.
5. `UserFactory`, `resources/js/types/auth.ts`, `pages/auth/register.tsx`, `pages/settings/profile.tsx`.
6. Extend `RegistrationTest` and `ProfileUpdateTest`.

### Change where users land after login

Set `home` in `config/fortify.php`. For a destination that depends on the user, bind your own `Laravel\Fortify\Contracts\LoginResponse` in `IdentityServiceProvider`, and `TwoFactorLoginResponse` for logins that pass the challenge.

## Testing

| Need                                   | Use                                                       |
| -------------------------------------- | --------------------------------------------------------- |
| Verified user                          | `User::factory()->create()` (password: `password`)        |
| Unverified user                        | `User::factory()->unverified()->create()`                 |
| User with two-factor on                | `User::factory()->withTwoFactor()->create()`              |
| Skip the password confirmation screen  | `->withSession(['auth.password_confirmed_at' => time()])` |
| Test that depends on a Fortify feature | `$this->skipUnlessFortifyHas(Features::registration())`   |
| Passkeys on for one test               | `$this->enablePasskeys()`                                 |

```bash
php artisan test --compact modules/Identity/tests
```
