# Plan: Verify the email of a new Google account only when Google hosts it

Status: accepted. Approved by: inyrdim

There is no separate intent or spec. The problem comes from the security review of [the email change](../2027-01-01-email-change/plan.md), and this plan changes requirement 6 of [the social login spec](../2026-12-26-social-login/spec.md).

## Problem

A new account made through Google always gets a verified email. For an address that is not on Gmail or Google Workspace, Google checked the owner once, when the Google account was created. The address may have a new owner since. Linking to an existing account already takes this into account with `hostsMailbox()`, but creating an account does not.

So a former owner of `ada@company.com` can sign up with their old Google account, and the product treats the address as proven:

- They can turn on two-factor authentication or add a passkey. The current owner is then stopped at the challenge after a password reset.
- An admin can give them a role with more permissions, and `identity:superadmin ada@company.com` makes them a superadmin. Both only check that the email is verified.
- The current owner cannot be invited, because the address already belongs to a verified user.

## Behavior

1. A new Google account is verified when Google hosts the mailbox (Gmail or Google Workspace), as today.
2. Any other new Google account is created unverified and logged in, and gets the normal verification email. Pages behind `verified` send the user to `/email/verify`.
3. **Decision A.** A new Google account is also verified when this browser opened an invitation for exactly that address, because that link was sent there. Accepting an invitation already verifies the email for the same reason.
4. Everything else about signing up stays: the default role, no password, the link to Google, and the refusals.
5. **Decision B.** `/email/verify` shows which address the email went to, and links to `/settings/profile` to use another one.

### Decision A: invited people

While registration is closed, Google only creates an account after an invitation was opened. With A, nothing changes for them. Without A they would get a verification email that they do not need, because accepting the invitation verifies them a moment later. The risk is the same as today: whoever has the link can already accept it.

### Decision B: the page `/email/verify`

These users never typed their address, and the page does not show it. Someone whose Google account still uses an old address cannot open the email at all, and the page only offers to send it again or to log out. `/settings/profile` already works for unverified users, but nothing on the page leads there. This is text and one link, without new routes.

## What this means for other flows

| Situation                                      | Result                                                                                                                                                            |
| ---------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Second Google login of an unverified account   | Logs in through the link, stays unverified, and sends no new email. `/email/verify` has the button for that                                                       |
| Unverified and without a password              | Cannot open `/settings/security` or delete the account before verifying, like everyone who is unverified. "Forgot password" works, and removes the link to Google |
| The current owner finds their address taken    | "Forgot password" gives them the account and removes the Google link. Two-factor authentication cannot be in the way, because the account was never verified      |
| The former owner opens the verification link   | Impossible without the mailbox. The link also needs a login to that same account, so the current owner cannot verify it for them by clicking                      |
| Registration closed, or a product with tenants | Same as today, with decision A                                                                                                                                    |

## Files that change

- `modules/Identity/src/Actions/ResolveSocialUser.php`: behavior 1 to 3. The controller already sends the email through the `Registered` event when the user is unverified.
- `modules/Identity/src/Support/OpenedInvitation.php`: only its description, because it now also verifies an address.
- `modules/Identity/tests/Feature/Auth/SocialLoginTest.php`, `modules/Identity/tests/Feature/Access/AcceptInvitationTest.php`: see Proof.
- `resources/js/pages/auth/verify-email.tsx`: behavior 5.
- `docs/authentication.md`: the table and the text about Google login, users without a password, and adding a provider.
- `docs/changes/2026-12-26-social-login/spec.md`: requirement 6 and a row under Concerns, both pointing here.

No migration, route, dependency, or contract.

## Existing tests that change

One test. Only its preparation changes, and every assertion stays.

- `SocialLoginTest`, "a new google account registers a verified user without a password": it signs up with `Ada@Example.com`, which Google does not host. It gets `'hd' => 'example.com'`, so that it is a Google Workspace address.

Three other tests in that file also create an account for an address that Google does not host: "a google account without a name uses the start of the email", "the session id changes on login", and "resetting the password locks out a google account that was linked before". None of them looks at the verification, so they stay as they are.

## Order of work

1. Write the new tests, and see them fail for the right reason.
2. `ResolveSocialUser`, and the preparation of the one existing test.
3. `/email/verify`.
4. Docs and the spec row.
5. Full gate, a look at the page in the browser, and the `boundary-reviewer` and `security-reviewer` subagents.

## Risks

- **Depends on the email change**, which keeps unverified users from turning on two-factor authentication and adding a passkey. It was merged while this change was built, so both are tested together.
- **What could break:** people who sign up with a Google account on another address have to open one email first. A product without working mail can no longer let them in.
- **Accounts from before this change** keep their verified email. The app never stored whether Google hosts the mailbox, so it cannot tell which ones to ask again.
- **Riskiest step:** the condition in `ResolveSocialUser`, because a mistake there either keeps the gap or sends every Google user to `/email/verify`. The tests cover both sides.
- **Rollback:** revert the commit. Nothing in the database changes shape.

## Proof

New tests in `SocialLoginTest`:

- A new account on an address that Google does not host is logged in, unverified, linked, and has the default role. It gets the verification email and is sent from the dashboard to `/email/verify`. Cases: another mail service, an empty Workspace domain, and a Gmail lookalike.
- A new account on Gmail or Google Workspace is verified and gets no email.
- A second Google login of an unverified account opens the same account, leaves it unverified, and sends no second email.

New test in `AcceptInvitationTest`:

- A new Google account after opening an invitation for that address is verified and gets no email, with registration open and closed. Opening an invitation for another address proves nothing.

Commands that must pass: `composer test`, `npm run check`, `npm run types:check`, `npm run build`

Manual check: `/email/verify` in light, dark, and mobile: the address, the link to the profile, and sending the email again.

## Changes during the build

- **`resources/js/layouts/auth/auth-simple-layout.tsx`** breaks long words in the description. The browser check showed that a long address was cut off on a phone. The invitation page shows an address in the same place, so it gains from this too.
- **The page does not say that an email was sent to the address it shows.** An unverified user who changes their address gets no email until they ask for one, which is older than this change. The text invites them to send it again instead.
