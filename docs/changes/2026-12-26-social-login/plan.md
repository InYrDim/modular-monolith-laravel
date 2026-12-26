# Plan: Social login (from spec.md 2026-12-26)

Status: accepted. Approved by: inyrdim

## Files that change

**Dependency and configuration**

- `composer.json`, `composer.lock`: add `laravel/socialite` ^5.33 through Composer.
- `config/services.php`: `google` credentials from the environment, with a relative callback address.
- `modules/Identity/config/identity.php`: new; the list of enabled providers.

**Backend, all in `modules/Identity`**

- `database/migrations/…_create_social_accounts_table.php`: new.
- `database/migrations/…_make_password_nullable_on_users_table.php`: new; keeps the column's other attributes.
- `database/factories/SocialAccountFactory.php`: new. `UserFactory.php`: add a `withoutPassword()` state.
- `src/Models/SocialAccount.php`: new. `src/Models/User.php`: add `socialAccounts()` and `hasPassword()`.
- `src/Support/SocialProviders.php`: new; the only place that decides whether a provider is enabled and configured, and that builds the button props.
- `src/Actions/ResolveSocialUser.php`: new; finds, links, or creates the user, or refuses with a reason (requirements 5 to 10).
- `src/Http/Controllers/SocialLoginController.php`: new; `redirect`, `confirm`, and `callback`.
- `src/Http/Middleware/ConfirmUserWithoutPassword.php`: new; asks for a recent confirmation only when the user has no password. Used when deleting an account.
- `src/Http/Requests/Settings/PasswordSetRequest.php`: new. `ProfileDeleteRequest.php`: require the password only when there is one.
- `src/Http/Controllers/Settings/SecurityController.php`, `ProfileController.php`: add `store` for the first password, and a `hasPassword` prop.
- `src/Providers/IdentityServiceProvider.php`: load the config, add the rate limiter, pass the button props to the login, register, and confirmation pages.
- `routes/web.php`: the four new routes, and the middleware on `profile.destroy`.

**Frontend, in `resources/js`**

- `components/social-login.tsx`: new; the Google button and separator, styled like `passkey-verify.tsx`.
- `pages/auth/login.tsx`, `register.tsx`, `confirm-password.tsx`: show the buttons and the error message.
- `pages/settings/security.tsx`, `pages/settings/profile.tsx`, `components/delete-user.tsx`: variants without a password.
- `types/auth.ts`: the provider type.

**Tests**

- `modules/Identity/tests/Feature/Auth/SocialLoginTest.php`, `SocialConfirmationTest.php`: new.
- `modules/Identity/tests/Feature/Settings/SecurityTest.php`, `ProfileUpdateTest.php`: add cases; existing cases stay unchanged.

**Documentation**

- `docs/authentication.md`: features, routes, rate limits, and the steps to get credentials, switch Google off and on, and add a provider.
- `docs/installation.md`, `docs/getting-started.md`, `docs/architecture/modules.md`, `README.md`: mention social login where features are listed.
- `modular-monolith-guide` and `project-bootstrap` skills, in all three folders.
- `.env.example`: the owner adds the two keys; agents may not write to this file.

## Order of work

1. Commit intent, spec, and plan.
2. Add Socialite, the configuration, both migrations, the models, and the factories. The suite stays green.
3. Write the failing tests from Proof.
4. Build login: provider check, resolving the user, controller, routes, two-factor handover.
5. Build confirmation, first password, and account deletion.
6. Build the frontend, then run `php artisan wayfinder:generate --with-form`.
7. Update the docs and skills.
8. Run the full gate, then the `boundary-reviewer` and `security-reviewer` subagents, and fix important findings.

## Risks

- **What could break:** code that assumes every user has a password. The affected places are the password update, account deletion, and password confirmation; each gets a test for both kinds of user. Existing tests must pass without edits.
- **What could break:** the login page when no credentials are set, which is the state of every fresh checkout. A test covers it.
- **Rollback:** the password migration cannot be reversed while accounts without a password exist. This is noted in the migration.
- **Riskiest step:** step 4, deciding which local account a Google login may open. All of it sits in `ResolveSocialUser`, every branch has a test, and the security review looks at it separately.

## Proof

Tests, using Socialite's fake:

- **Availability:** button and endpoints with Google enabled, without credentials, and switched off; an unknown provider returns 404.
- **Login:** linked account; new account is verified and has no password; verified local account gets linked; unverified local account is refused and nothing is linked; an account already linked to another Google account is refused; unverified or missing Google email is refused; closed registration refuses new users and still admits existing ones.
- **Security:** a user with two-factor authentication lands on the challenge and stays a guest; the session ID changes; cancel and invalid state return to the login page; the eleventh request within a minute is refused.
- **Confirmation:** the linked account confirms; another Google account does not; guests cannot start it.
- **Without a password:** first password needs a recent confirmation and is refused when one exists; deletion redirects to the confirmation page first, then succeeds; password login fails.
- **With a password:** changing the password and deleting the account still require it.
- **Data:** deleting a user removes the link.

Commands that must pass: `composer test`, `npm run check`, `npm run types:check`, `npm run build`.

Manual check: `/login`, `/register`, and `/settings/security` in the browser with placeholder credentials. The owner tries one real Google login before release.

## Changes during the build

- Added `src/Exceptions/SocialLoginRefused.php`, which carries the reason a login is refused, and `src/Actions/Fortify/ChallengeSocialLogin.php`, which reuses Fortify's own two-factor redirect instead of copying its session keys.
- The confirmation page is now titled "Confirm access", since a password is no longer the only way to confirm.
- Added a case to `AuthenticationTest.php`: password login fails for a user without a password.
- `tests/TestCase.php`: `configureGoogleLogin()`, so the tests keep passing in a product that switches Google off. Only the "by default" test needs editing there.
- `docs/best-practices.md`: names `Identity` as the exception to the table prefix rule. The spec's `social_accounts` stays.
- `src/Actions/Fortify/ResetUserPassword.php`: a password reset removes the linked accounts. Found in the security review: without it, someone who changes the email of their own Google account to a victim's address keeps access after the victim takes the account over with a reset. Requirement 19 still holds, since changing the email alone keeps the link.
- Requirement 7 was narrowed after the security review, approved by inyrdim: an existing account is linked only when Google hosts its mailbox. `SocialProviders::hostsMailbox()` decides that.
- After merging `main`, which logs out other devices when a password changes: added `src/Listeners/MarkSessionWithoutPassword.php`, and `SecurityController::store()` logs the current device in again. Without them, sessions of a user without a password survive a first password or a reset. Covered in `OtherDevicesLogoutTest.php`.
- `ResolveSocialUser` compares the email again in PHP, because MySQL's default collation also matches accented lookalikes. The suite runs on SQLite and cannot show the difference.
- The rate limit counts per endpoint and IP address, so starting a login and returning from Google do not use up each other's requests.
