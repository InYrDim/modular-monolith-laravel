# Plan: Protect changing an email address (from two open concerns in [the roles spec](../2026-12-27-roles-and-tenancy/spec.md))

Status: accepted. Approved by: inyrdim

There is no separate intent or spec: the two concerns state the problem, and the decision below was made with this plan.

## Problem

1. `PATCH settings/profile` only needs a login. Someone with a stolen session can change the email to their own, verify it, reset the password, and take over the account.
2. Fortify's endpoints for two-factor authentication and passkeys do not need a verified email. Someone can register an address they do not own and turn on two-factor authentication there. After a password reset, the real owner is stopped at the challenge.

## Behavior

1. Changing the email asks for the current password. A user without a password passes `RequirePassword` instead. Changing only the name asks for nothing.
2. Saving the profile is limited to 6 times per minute, because the form would otherwise be a way to guess the password.
3. Turning on two-factor authentication, confirming it, and adding a passkey need a verified email. Turning them off does not.
4. A password reset keeps two-factor authentication, as before.
5. An account with a verified email keeps that email until someone opens the link sent to the new address, while logged in to the same account. Until then the new address is stored in `users.pending_email`.
6. An account with an unverified email changes it at once, so a typing mistake at registration can be corrected.

### Why wait for the new address (5)

The question was what happens when a verified account with two-factor authentication moves to an address of someone else. The alternative was to change the email at once, and to remove two-factor authentication and all passkeys. That is a smaller change, but it weakens the account of everyone who changes their email, and a passkey that is added at the same moment would stay. Waiting means that an account with two-factor authentication always has a proven address, and that a typing mistake costs nothing.

## Files that change

**Identity**

- `database/migrations/2027_01_01_000001_add_pending_email_to_users_table.php`: new.
- `src/Http/Requests/Settings/ProfileUpdateRequest.php`: the current password, or the confirmation, when the email changes (1).
- `src/Actions/ChangeEmail.php`: new; changes the email at once, or stores it and sends the link (5, 6).
- `src/Actions/ConfirmEmailChange.php`: new; takes over the new address (5).
- `src/Notifications/ConfirmEmailChangeNotification.php`: new.
- `src/Actions/CancelEmailChange.php`: new; used by the page, and by every place that sets a new password.
- `src/Actions/Fortify/ResetUserPassword.php`, `src/Http/Controllers/Settings/SecurityController.php`: a new password cancels a waiting change.
- `src/Http/Controllers/Settings/EmailChangeController.php`: new; opens the link, and withdraws a change.
- `src/Http/Controllers/Settings/ProfileController.php`: uses `ChangeEmail`.
- `src/Http/Middleware/RequireVerifiedEmail.php`: new; covers the four endpoints that add a way to log in (3).
- `src/Models/User.php`, `database/factories/UserFactory.php`, `routes/web.php`, `src/Providers/IdentityServiceProvider.php`.
- `tests/Feature/Settings/EmailChangeTest.php`, `tests/Feature/Auth/VerifiedEmailRequirementTest.php`: new.

**Host**

- `config/fortify.php`: adds the middleware to Fortify's routes, next to `throttle:guest-forms`.
- `resources/js/pages/settings/profile.tsx`, `resources/js/types/auth.ts`: the password field, and the address that waits for confirmation.

**Documentation**

- `docs/authentication.md`, the `modular-monolith-guide` skill in its three folders, and the two rows in the roles spec.

## Existing tests that change

Approved with this plan. Only the preparation changes, every assertion stays. In the first one, the check that the new email is unverified says less than before, because the user now starts unverified. What happens to a verified email is in `EmailChangeTest`.

- `ProfileUpdateTest`, "profile information can be updated": an unverified user, and the current password.
- `ProfileUpdateTest`, "email is stored in lowercase so the user can still log in": the same.
- `SocialLoginTest`, "resetting the password locks out a google account that was linked before": prepares the situation directly, because the profile page no longer leads to it.

## Order of work

1. Write the failing tests.
2. Migration, actions, notification, request, controllers, and routes.
3. The middleware for Fortify's endpoints.
4. The profile page, then `php artisan wayfinder:generate --with-form`.
5. Docs, the guide skill, and the rows in the roles spec.
6. Full gate, a check in the browser, and the `boundary-reviewer` and `security-reviewer` subagents.

## Risks

- **What could break:** users who change their email. They now need their password, and keep the old address until they open the link.
- **What could break:** a product that sets `fortify.middleware` itself loses the check for verified emails. The docs say what the entry does.
- **Accounts from before this change** that have two-factor authentication and an unverified email keep both. Nothing here can tell an owner from a stranger. They can only move to an address after opening its link.
- **Riskiest step:** opening the link, because it changes the address that a password reset goes to. It needs the login, a signature, and the address that is still waiting, and the unique index decides when two accounts want the same address.
- **Rollback:** the migration can be reversed. That forgets the addresses that wait for confirmation.

## Proof

- **Password (1, 2):** missing and wrong password, a recent confirmation that does not replace the password, a user without a password before and after confirming, a name change that asks for nothing, and the limit.
- **Verified email (3):** each of the four endpoints refuses an unverified user and accepts a verified one; two-factor authentication can still be turned off.
- **New password:** changing, setting, and resetting it cancel a waiting change, and the old link is refused.
- **Waiting for the new address (5, 6):** the old email, its verification, and two-factor authentication stay; the link changes the email once; a link for another user, for a replaced or withdrawn address, without a signature, or too old is refused; an address that got an account meanwhile is refused; an unverified account changes at once and gets no verification from a link to the old address.
- **Commands that must pass:** `composer test`, `npm run check`, `npm run types:check`, `npm run build`
- **Manual check:** `/settings/profile` with and without a password: the password field, the address that waits, the link from the mail, and withdrawing. Light, dark, and mobile.

## Changes during the build

- **`DELETE settings/profile/email`** is a second route, which withdraws a change. Without it, the page would keep saying that an address waits, also when the user has given up.
- **`User::markEmailAsVerified()`** compares the email in the database first. Opening the link for the old address at the same moment as changing an unverified email would otherwise verify the new one, and so open the way to two-factor authentication.
- **The middleware has the alias `login-methods`**, like `registration` next to it in `config/fortify.php`.
- **The link has its own limit.** `throttle:6,1` counts per user and not per route, so saving the profile six times blocked the link. The review found this. Saving the profile, changing the password, and password confirmation keep sharing one count, so switching forms gives no extra guesses.
- **A new password cancels a waiting change.** The review found that someone who knew the old password could leave a link behind that still worked after the owner's reset.
- **Deleting the account has the same limit as saving the profile.** That form checks the password too and had no limit. For the last admin it refuses after the password check, so it told a right guess from a wrong one without deleting anything.
- **An unverified account that is already secured waits for the link too**, which narrows behavior 6. It can only be an account from before this change.
- **Capitals do not count as a new email**, because the page would not show the password field for them.
- **The mail is sent after the transaction**, like invitations, so a slow mail server does not keep the user's row locked.
- **The work starts from `main`**, because the branch with the roles was merged meanwhile.
