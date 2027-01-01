# Authentication

Authentication is session-based and built on [Laravel Fortify](https://laravel.com/docs/fortify). Fortify supplies the routes and controllers; `modules/Identity` supplies the rules, the user model, and the settings pages; React supplies the screens. Login with Google runs on [Laravel Socialite](https://laravel.com/docs/socialite).

## Where the code lives

| Concern                                         | Location                                                                                                              |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Enabled features, home path, limiter names      | `config/fortify.php`                                                                                                  |
| Guard, user provider, password reset expiry     | `config/auth.php`                                                                                                     |
| Fortify actions, Inertia screens, rate limiters | `modules/Identity/src/Providers/IdentityServiceProvider.php`                                                          |
| Create a user, reset a password                 | `modules/Identity/src/Actions/Fortify/`                                                                               |
| Change the email, and confirm the new address   | `modules/Identity/src/Actions/ChangeEmail.php`, `ConfirmEmailChange.php`                                              |
| Enabled social login providers                  | `modules/Identity/config/identity.php`                                                                                |
| Social login credentials                        | `config/services.php`                                                                                                 |
| Which account a social login opens              | `modules/Identity/src/Actions/ResolveSocialUser.php`                                                                  |
| Social login endpoints, provider rules          | `modules/Identity/src/Http/Controllers/SocialLoginController.php`, `modules/Identity/src/Support/SocialProviders.php` |
| Validation rules for profile and password       | `modules/Identity/src/Concerns/`                                                                                      |
| Ending sessions when a password is set          | `bootstrap/app.php`, `modules/Identity/src/Listeners/MarkSessionWithoutPassword.php`                                  |
| Profile, password, and account deletion         | `modules/Identity/src/Http/Controllers/Settings/`                                                                     |
| User model, factory, migrations                 | `modules/Identity/src/Models/User.php`, `modules/Identity/database/`                                                  |
| Password policy, URL pinning                    | `app/Providers/AppServiceProvider.php`                                                                                |
| Screens                                         | `resources/js/pages/auth/`, `resources/js/pages/settings/`                                                            |
| Tests                                           | `modules/Identity/tests/Feature/Auth/`, `.../Feature/Settings/`                                                       |

## Features

| Feature                   | Default | Notes                                                                                                                       |
| ------------------------- | ------- | --------------------------------------------------------------------------------------------------------------------------- |
| Registration              | On      | Open to anyone; see [Close registration](#close-registration). Closed with [tenants](roles-and-tenants.md#choose-the-shape) |
| Password reset            | On      | Links expire after 60 minutes, one email per 60 seconds                                                                     |
| Email verification        | On      | `User` implements `MustVerifyEmail`; a verified email changes once [the link is opened](#flows)                             |
| Two-factor authentication | On      | TOTP with recovery codes; needs a verified email, and setup must be confirmed with a code                                   |
| Google login              | On      | Hidden until its credentials are set; see [Set up Google login](#set-up-google-login)                                       |
| Passkeys                  | Off     | Implemented and tested; adding one needs a verified email. See [Enable passkeys](#enable-passkeys)                          |

Roles, permissions, and invitations are described in [roles-and-tenants.md](roles-and-tenants.md). Not included: API tokens. Settle the API contract first ([architecture/modules.md](architecture/modules.md#module-provider)).

## Flows

**Registration.** `POST /register` runs `CreateNewUser`, which also gives the user the default role, logs the user in, and sends the verification email. Routes behind `verified` redirect to `/email/verify` until the link is opened.

**Login.** `POST /login` lowercases the email, then checks the credentials. An account with confirmed two-factor authentication goes to `/two-factor-challenge` and is only logged in after a valid code or recovery code. Everyone else goes to `/dashboard` (`home` in `config/fortify.php`). With tenants, someone who is not in one yet goes on to the list or the choice of tenants.

**Google login.** The login and register pages send the visitor to Google, which returns them to `/auth/google/callback`. What happens next depends on the Google account:

| Google account                                                | Result                                                                                                                                                                                                                                                                                          |
| ------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Already linked                                                | Logs in                                                                                                                                                                                                                                                                                         |
| Its email is unknown here                                     | Creates an account without a password and logs in. Gmail and Google Workspace addresses are verified at once, others need the verification email. When registration is closed, only for someone who opened an [invitation](roles-and-tenants.md#invitations) for that email in the same browser |
| Its email belongs to a local account with a verified email    | Gmail and Google Workspace addresses: links the two and logs in. Refused for other addresses, and when that account is linked to a different Google account                                                                                                                                     |
| Its email belongs to a local account with an unverified email | Refused. Otherwise someone could register an address they do not own and wait for its owner to log in                                                                                                                                                                                           |
| Google has not verified its email                             | Refused                                                                                                                                                                                                                                                                                         |

The limits on other addresses follow [Google's advice](https://developers.google.com/identity/gsi/web/guides/verify-google-id-token): Google checked such an address once, when the Google account was created, and it may have a new owner since. An existing account is not linked through it, so its user keeps logging in with their password. New users are sent to `/email/verify`, and logging in with Google again does not verify them. Only someone who opened an invitation for that address in the same browser skips this, because the link was sent there.

Two-factor authentication still applies after Google. There is no "Remember me", so the login lasts as long as the session. The link is stored in `social_accounts` under Google's user ID, so changing the email address on either side keeps it. No Google tokens are stored.

Resetting a forgotten password removes the links, because it is also how an owner takes back an account someone else got into. At the next Google login the account is linked again under the same rules as any existing account, so users whose address is not on Gmail or Google Workspace log in with their password from then on.

**Email change.** At `/settings/profile`, with the current password, because whoever controls the email can reset the password. Users without a password confirm it is them instead. What happens next depends on the current email:

- **Verified:** it stays in use, and the new address waits in `users.pending_email`. The user opens the link sent there, while logged in to the same account, and only then the email changes. The link works for 60 minutes. Saving another address replaces it, and the user can cancel the change. A new password, also through a reset, cancels it too, because someone else may have asked for it.
- **Not verified:** it changes at once, so a typing mistake at registration can be corrected. The new address is not verified either. An account that already has two-factor authentication or a passkey waits for the link instead.

To change an email in your own code, use the `ChangeEmail` action instead of writing to `email`.

**Account deletion.** At `/settings/profile`, after confirming the password. The last superadmin and the last `admin` of a tenant are refused, with a message that says what to do first.

**Users without a password.** Google login creates accounts whose `password` is null, and password login always fails for them. They set a first password at `/settings/security`, which needs a verified email, or through "Forgot password" while logged out. Check with `$user->hasPassword()` before asking anyone for a password.

**Two-factor setup.** At `/settings/security` the user enables the feature, scans the QR code, and confirms with a code. It is active only after that confirmation. An unverified user is sent to `/email/verify` instead.

**Password confirmation.** Sensitive pages ask for the password again and remember the answer for three hours (`AUTH_PASSWORD_TIMEOUT`, in seconds). `/settings/security` and every two-factor endpoint require it. Users with a linked Google account can choose "Confirm with Google" instead. Google offers no documented way to force retyping its password, so this proves that the browser is still logged in to the linked Google account, not that its owner is at the keyboard.

## Routes

| Method and path                           | Name                                 | Access                                                                                                 |
| ----------------------------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------------------ |
| `GET`, `POST /login`                      | `login`, `login.store`               | Guest                                                                                                  |
| `POST /logout`                            | `logout`                             | Logged in                                                                                              |
| `GET`, `POST /register`                   | `register`, `register.store`         | Guest; 404 with tenants                                                                                |
| `GET`, `POST /forgot-password`            | `password.request`, `password.email` | Guest                                                                                                  |
| `GET /reset-password/{token}`             | `password.reset`                     | Guest                                                                                                  |
| `POST /reset-password`                    | `password.update`                    | Guest                                                                                                  |
| `GET /email/verify`                       | `verification.notice`                | Logged in                                                                                              |
| `GET /email/verify/{id}/{hash}`           | `verification.verify`                | Logged in, signed URL                                                                                  |
| `GET`, `POST /two-factor-challenge`       | `two-factor.login`, `.login.store`   | Guest, mid-login                                                                                       |
| `GET`, `POST /user/confirm-password`      | `password.confirm`, `.confirm.store` | Logged in                                                                                              |
| `GET /auth/{provider}/redirect`           | `social.redirect`                    | Guest                                                                                                  |
| `GET /auth/{provider}/confirm`            | `social.confirm`                     | Logged in                                                                                              |
| `GET /auth/{provider}/callback`           | `social.callback`                    | Return from the provider                                                                               |
| `GET`, `PATCH /settings/profile`          | `profile.edit`, `profile.update`     | Logged in; a new email also needs the current password, or password confirmation for users without one |
| `GET /settings/profile/email/{id}/{hash}` | `email-change.confirm`               | Logged in, signed URL                                                                                  |
| `DELETE /settings/profile/email`          | `email-change.destroy`               | Logged in                                                                                              |
| `DELETE /settings/profile`                | `profile.destroy`                    | Verified, current password; password confirmation for users without one                                |
| `GET /settings/security`                  | `security.edit`                      | Verified, password confirmation                                                                        |
| `POST /settings/password`                 | `user-password.store`                | Verified, password confirmation, no password yet                                                       |
| `PUT /settings/password`                  | `user-password.update`               | Verified, current password                                                                             |
| `GET /settings/appearance`                | `appearance.edit`                    | Verified                                                                                               |
| `GET /no-access`                          | `access.none`                        | Logged in                                                                                              |
| `GET /tenants/choose`                     | `tenants.choose`                     | Verified; 404 without tenants                                                                          |
| `GET /invitations/{token}`                | `invitations.show`                   | Anyone with the link                                                                                   |
| `POST /invitations/{token}/accept`        | `invitations.accept`                 | Anyone with the link; an existing account must log in first                                            |

Managing users and tenants is described in [roles-and-tenants.md](roles-and-tenants.md), and the two-factor management endpoints live under `/user/two-factor-*`. Run `php artisan route:list` for the complete list.

## Security defaults

**Password policy.** In production: at least 12 characters with mixed case, numbers, and symbols, and not found in a known breach. Every other environment uses Laravel's default minimum of 8 characters. All forms share it through `Password::defaults()` in `AppServiceProvider`.

**Rate limits.**

| Endpoint                                                     | Limit                             |
| ------------------------------------------------------------ | --------------------------------- |
| Login                                                        | 5 per minute per email and IP     |
| Two-factor challenge                                         | 5 per minute per login attempt    |
| Passkeys                                                     | 10 per minute per credential, IP  |
| Email verification link, password confirmation               | 6 per minute                      |
| Email change link                                            | 6 per minute                      |
| Social login                                                 | 10 per minute per endpoint and IP |
| Set or change password, save the profile, delete the account | 6 per minute                      |
| Registration, password reset link, password reset            | 10 per minute per form and IP     |
| Sending invitations, creating a tenant                       | 10 per minute per user            |
| Opening or accepting an invitation                           | 10 per minute per endpoint and IP |

Over the limit, the visitor sees the error page with the time to wait and a button back to the form. Password reset emails are also limited to one per 60 seconds per account. Saving the profile, deleting the account, setting or changing the password, password confirmation, and email verification share one count per user, so switching forms gives no extra guesses at the password. The limiters are in `IdentityServiceProvider`; `guest-forms` covers the forms that Fortify has no limiter option for. Limits per IP need a correct `TRUSTED_PROXIES`: behind an unknown proxy, all visitors share one address and lock each other out.

**Other devices.** Resetting, changing, or setting a first password logs the user out on every other device at its next request. The device that set the password stays logged in. `authenticateSessions()` in `bootstrap/app.php` does this for every route in the `web` group, and `MarkSessionWithoutPassword` covers sessions that started before the user had a password.

**Verified email first.** Turning on two-factor authentication and adding a passkey need a verified email. Otherwise someone could register an address they do not own and secure it, and its owner could not take the account back with a password reset. Together with [the email change](#flows), this means that an account with two-factor authentication always has an address that its user has proven. `login-methods` in `config/fortify.php` checks it on Fortify's routes, so keep that entry when you change the list. A password reset never removes two-factor authentication.

**Trusted URLs.** Reset and verification links are always built from `APP_URL`, never from the request's `Host` header, and requests for other hosts are rejected outside `local`. Keep `APP_URL` correct in every environment.

## Protect a route

```php
use Illuminate\Auth\Middleware\RequirePassword;

Route::middleware(['auth', 'verified', 'tenant'])->group(function () {
    Route::get('reports', ReportController::class)->name('reports.index');

    Route::delete('reports/{report}', [ReportController::class, 'destroy'])
        ->middleware(RequirePassword::class)
        ->name('reports.destroy');
});
```

`auth` and `verified` prove who the user is, and `tenant` that they have a role, in the current tenant if there are several. To ask for a permission, add `can:<permission>` ([roles-and-tenants.md](roles-and-tenants.md#protect-a-page)). Whether they may touch this record is a policy: put it at `modules/<Name>/src/Policies/<Model>Policy.php`, where Laravel finds it without registration.

## Read the current user

- PHP: `$request->user()`.
- React: `usePage().props.auth.user`, and `auth.can` with their permissions. `HandleInertiaRequests` shares both, and `resources/js/types/auth.ts` types them.

The whole model is shared with the browser except the attributes in `#[Hidden]` on `User`. Add every new sensitive column there.

Other modules do not import `User`. They store `user_id` and read user data through a contract ([architecture/modules.md](architecture/modules.md#contracts)).

## Common changes

After any change to routes or features, run `php artisan wayfinder:generate --with-form`.

### Close registration

In a product with tenants it is closed already, because nobody could say which tenant a new user belongs to. For one organization:

1. Comment out `Features::registration()` in `config/fortify.php`.
2. Remove the `register` import and link from `resources/js/pages/auth/login.tsx` and `resources/js/pages/welcome.tsx`, and delete `resources/js/pages/auth/register.tsx`.
3. Remove `Fortify::registerView(...)` from `IdentityServiceProvider`.
4. Run `npm run types:check`.

People can still get an account through an [invitation](roles-and-tenants.md#invitations). `Registration::isOpen()` is the one place that decides, for Fortify, Google, and the `canRegister` prop.

Step 2 is required: Wayfinder generates nothing for a disabled route, so a leftover import breaks the build. The registration tests skip themselves.

The same applies to the other features. Before disabling one, find the pages that import its routes, for example `grep -rn "@/routes/two-factor" resources/js`. Disabling email verification also means removing `MustVerifyEmail` from `User` and the `verified` middleware from the routes.

### Set up Google login

Google login is on by default, but the button stays hidden and its endpoints return 404 until both credentials are set.

1. In the [Google Cloud console](https://console.cloud.google.com/auth/clients), pick a project and complete the consent screen. The app only asks for the name, email address, and profile, so add no other scopes.
2. Create a client of type **Web application**. Under **Authorized redirect URIs** add `<APP_URL>/auth/google/callback`, one entry per environment.
3. Copy the secret straight away, because Google shows it only once. Set both values in `.env`, or in the platform's environment on a server:

    ```dotenv
    GOOGLE_CLIENT_ID=
    GOOGLE_CLIENT_SECRET=
    ```

4. Run `php artisan config:clear` and open `/login`. "Continue with Google" appears.

**Local addresses.** Google accepts `http` only for `localhost`, and refuses domains without a public ending, which includes the `.test` domains of Herd. To try it locally, register `http://localhost:8000/auth/google/callback`, set `APP_URL=http://localhost:8000`, and run `composer dev`. Open exactly that address: on `127.0.0.1` the login loses its session.

**When it fails.**

- `redirect_uri_mismatch` on Google's page: the registered address differs from `<APP_URL>/auth/google/callback`. The scheme, port, and trailing slash must match exactly.
- "Could not continue with Google" on every attempt: the session is lost on the way back. Keep `SESSION_SAME_SITE` at `lax`, the default; `strict` drops the session cookie when Google redirects back. Other causes are in `storage/logs/laravel.log`, such as a wrong secret or `cURL error 60` ([installation.md](installation.md#troubleshooting)).

### Switch Google login off

Comment out `'google'` in `modules/Identity/config/identity.php`, then update the "by default" test in `modules/Identity/tests/Feature/Auth/SocialLoginTest.php`. The button disappears and the endpoints return 404; no page or route needs editing. To switch it off in one environment only, leave its credentials empty.

Do this with existing users in mind:

- Users who have a password log in with it as before.
- Users who only ever used Google cannot log in until they set a password through "Forgot password". Tell them first, and keep `Features::resetPasswords()` on.
- Nobody is logged out. Switching Google on again brings the links back; users who reset their password meanwhile need a Gmail or Google Workspace address to be linked again.

### Add another social provider

Example: GitHub.

1. `config/services.php`: add `github` with `client_id`, `client_secret`, and `'redirect' => '/auth/github/callback'`. [Socialite](https://laravel.com/docs/socialite) lists the providers it supports; others need a community package.
2. `modules/Identity/config/identity.php`: add `'github'` to the list.
3. `SocialProviders::verifiedEmail()`: add a `match` arm that returns true only when the provider says it verified the email. Until you do, that provider can neither create nor link an account. Do the same in `hostsMailbox()` only if the provider also runs the mailbox, as Google does for Gmail; most providers do not, and then existing users keep using their password and new users verify their email first. Never return true unconditionally in either: a stranger could get into an existing account, or pass for the owner of an address.
4. `resources/js/components/social-login.tsx`: add the icon. The button text comes from the provider name ("Github"); change `SocialProviders::label()` if the spelling matters.
5. Cover each new `match` arm in `SocialLoginTest`, including the refusals.

Routes, buttons, confirmation, and rate limits pick up the new provider from the list.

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

| Need                                   | Use                                                                                   |
| -------------------------------------- | ------------------------------------------------------------------------------------- |
| Verified user                          | `User::factory()->create()` (password: `password`)                                    |
| User with another role, or none        | See [roles-and-tenants.md](roles-and-tenants.md#testing)                              |
| Unverified user                        | `User::factory()->unverified()->create()`                                             |
| User with two-factor on                | `User::factory()->withTwoFactor()->create()`                                          |
| Skip the password confirmation screen  | `->withSession(['auth.password_confirmed_at' => time()])`                             |
| User without a password                | `User::factory()->withoutPassword()->create()`                                        |
| Linked Google account                  | `SocialAccount::factory()->for($user)->create()`                                      |
| Google login on for one test           | `$this->configureGoogleLogin()`, with `Socialite::fake('google', ...)` for the answer |
| Test that depends on a Fortify feature | `$this->skipUnlessFortifyHas(Features::registration())`                               |
| Passkeys on for one test               | `$this->enablePasskeys()`                                                             |

```bash
php artisan test --compact modules/Identity/tests
```
