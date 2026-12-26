# Intent: Social login

Author: inyrdim. Status: accepted. Record: none

## Problem

A product built from this template can only offer email and password. Every product that wants "Continue with Google" has to build it from scratch, and nothing documents how to switch such a feature on or off.

## Proposed outcome

- A new product offers login with Google by default, once its Google credentials are filled in.
- A product owner can switch social login off, and back on, by following a short page in the docs.
- With social login off, no trace of it remains for users: no button and no reachable endpoint.
- Email and password login keeps working exactly as it does today.

## Affected users and systems

- Visitors who register or log in, and existing users whose email matches a Google account.
- `modules/Identity`: users, login, account settings.
- The login and registration pages.
- `docs/authentication.md`, `docs/getting-started.md`, and the `modular-monolith-guide` and `project-bootstrap` skills.

## Constraints

- Needs the new dependency `laravel/socialite` (5.33), which brings in three more packages. A dry run installs without changing any existing package. Dependency changes need explicit approval.
- Google credentials belong to each product. The template ships without any and must work without them, including in tests and CI.
- Nobody may gain access to an existing account only because an email address matches.
- Two-factor authentication must not be bypassed.
- Committed migrations stay unchanged.

## Open questions

Each question has a suggested answer, which applies if the intent is accepted without comment.

- **What should happen when a Google email already belongs to a local account?** Suggested: connect them only when both Google and this application have verified that email. Otherwise ask the user to log in with their password first. Someone could have registered the address without owning it.
- **What do users see before Google credentials are configured?** Suggested: no Google button, although the feature is on by default.
- **How do Google-only users pass screens that ask for a password (security settings, account deletion)?** Today every user has a password. Suggested: they set one through the existing "forgot password" email.
- **Does a Google login still ask for the two-factor code when the user has it enabled?** Suggested: yes.
- **If registration is closed, may Google create new accounts?** Suggested: no, only existing users can log in.
- **Are other providers (GitHub, Facebook) part of this change?** Suggested: no, only Google, with a documented way to add one later.
