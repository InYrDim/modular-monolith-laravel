# Spec: Social login (from intent.md 2026-12-26)

Status: accepted. Approved by: inyrdim

## Requirements

**Availability**

1. Google is enabled by default. The login and register pages show "Continue with Google" when Google is enabled and both credentials are set.
2. When credentials are missing, the button is hidden and the Google endpoints return 404.
3. When Google is removed from the enabled providers, the button is hidden and the endpoints return 404. Nothing else needs editing.
4. An unknown provider name in the URL returns 404.

**Logging in**

5. When the Google account is already linked, the user is logged in and sent to the page they wanted, or to the dashboard.
6. When the Google account is new and its email is unknown, an account is created with that name and email, linked, and logged in. Its email is marked as verified when Google hosts that mailbox; any other address gets the verification email, unless this browser opened an invitation for it. Changed on 2027-01-01 in [a change of its own](../2027-01-01-google-sign-up-verification/plan.md).
7. When the email belongs to a local account with a verified email, and Google hosts that mailbox (Gmail or Google Workspace), the Google account is linked to it and the user is logged in. For any other address the login is refused, and the login page asks for the password. If that account is already linked to a different Google account, the login is refused with a message.
8. When the email belongs to a local account with an unverified email, nobody is logged in and nothing is linked. The login page asks the user to log in with their password and verify their email first.
9. When Google has not verified the email, or sends none, nobody is logged in and nothing is created.
10. When registration is disabled, requirement 6 is replaced by a message on the login page. Requirements 5 and 7 still apply.
11. When the user has confirmed two-factor authentication, they reach the two-factor challenge and are logged in only after passing it.
12. When the user cancels at Google, or Google returns an error or an invalid state, the login page shows a general message.
13. The session ID changes on every successful login.
14. The endpoints accept 10 requests per minute per IP address.

**Users without a password of their own**

15. The password confirmation page offers "Confirm with Google" to every user with a linked Google account. Choosing the linked account counts as a password confirmation. Choosing any other account confirms nothing and shows a message.
16. A user without a password sees no password field on that page. In the security settings they get a "Set password" form without the current password field.
17. Setting a first password requires a recent confirmation, and is refused when the user already has a password.
18. A user without a password can delete their account after a recent confirmation. Without one, they are sent to the confirmation page first. Users with a password still type it.

**Data**

19. Deleting a user deletes their links. Changing the email locally keeps the link.
20. No Google tokens are stored.

**Documentation**

21. `docs/authentication.md` explains how to get Google credentials, switch Google off and on, and add another provider. It says what switching off means for existing Google users.
22. `docs/installation.md`, `docs/getting-started.md`, and the `modular-monolith-guide` and `project-bootstrap` skills match the new behavior.

## Out of scope

- Providers other than Google.
- Linking or unlinking Google in the account settings.
- Importing the Google profile picture.

## Design

- **Home:** `modules/Identity`. It owns users and login, and no other module is involved.
- **Data:** new table `social_accounts` in Identity: `user_id` (cascades on delete), `provider`, `provider_id`, timestamps. Unique on `provider` + `provider_id`, and on `user_id` + `provider`. `users.password` becomes nullable in a new migration, so the app knows who has no password. Laravel rejects every password login for such an account.
- **Configuration:** enabled providers are a list in a new `modules/Identity/config/identity.php`, with `google` in it. Commenting it out switches it off, the same way features work in `config/fortify.php`. Credentials go in `config/services.php` from `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`. The callback address is relative, so it follows `APP_URL`.
- **Cross-module:** none.
- **HTTP/UI:** `social.redirect` (`GET /auth/{provider}/redirect`, guests), `social.confirm` (`GET /auth/{provider}/confirm`, logged in), and `social.callback` (`GET /auth/{provider}/callback`), which serves both so that only one address is registered at Google. `user-password.store` (`POST /settings/password`) sets the first password. Pages receive the social addresses as props, because optional routes must not be imported by pages.
- **Two-factor:** reuses the Fortify challenge by placing the same session values as the password login.
- **Authorization:** no new policies. A visitor only gains access through a Google identity that is linked, or whose mailbox Google hosts and whose email is verified here.
- **Dependency:** `laravel/socialite` ^5.33, approved with the intent.

## Concerns (mandatory)

| Area     | Concern                                                                                                                                                           | Owner   | Resolution                                                                                                                                                                                |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Security | Someone registers a victim's email first, then the victim's Google login is attached to that account                                                              | inyrdim | Resolved: requirement 8 refuses unverified local accounts                                                                                                                                 |
| Security | Google verified an address it does not host only once, when the Google account was created. A former owner of that address could open the current owner's account | inyrdim | Resolved: requirement 7 links Gmail and Google Workspace addresses only, as Google recommends. Added after the security review                                                            |
| Security | A former owner of an address that Google does not host could sign up with it and count as its verified owner                                                      | inyrdim | Resolved on 2027-01-01 in [a change of its own](../2027-01-01-google-sign-up-verification/plan.md): such an account has to open the verification email, or an invitation for that address |
| Security | The message in requirement 8 reveals that an account exists                                                                                                       | inyrdim | Accepted: only someone who controls that email at Google sees it                                                                                                                          |
| Security | Google login skips two-factor authentication                                                                                                                      | inyrdim | Resolved: requirement 11, with a test                                                                                                                                                     |
| Security | A forged callback logs a user in to someone else's account                                                                                                        | inyrdim | Resolved: Socialite's state check stays on, requirement 12                                                                                                                                |
| UX       | Users without a password get stuck where the app asks for one, and logged-in users cannot open the "forgot password" page the intent suggested                    | inyrdim | Resolved: requirements 15 to 18, the pattern django-allauth, Firebase, and Better Auth use                                                                                                |
| Security | Google offers no documented way to force retyping the Google password, so a confirmation only proves the browser is still logged in to the linked account         | inyrdim | Accepted: same three-hour window as a password confirmation; documented                                                                                                                   |
| Data     | Switching Google off locks out users who never set a password                                                                                                     | inyrdim | Resolved: they use "forgot password" while logged out; documented under requirement 21                                                                                                    |
| Ops      | `.env.example` needs the two Google keys, and agents may not read that file                                                                                       | inyrdim | Resolved: the owner added `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`; the feature works without them                                                                                   |
| Ops      | Tests use Socialite's fake, so they do not prove the real connection to Google                                                                                    | inyrdim | Resolved for Gmail: on 2026-12-26 the owner signed up, confirmed with Google, and set a first password. **Open**: linking an existing account, and a Google Workspace account             |
| Ops      | `SESSION_SAME_SITE=strict` drops the session when Google redirects back                                                                                           | inyrdim | Resolved: the default is `lax`; documented                                                                                                                                                |
