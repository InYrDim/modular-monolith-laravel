# Plan: Roles and permissions, for a single organization or for provider and tenants (from spec.md 2026-12-27)

Status: accepted. Approved by: inyrdim

The work is two pull requests. Numbers in brackets are the requirements in `spec.md`. `Identity` means `modules/Identity`.

## Files that change

### Pull request 1: roles, users, and invitations (the single shape, complete)

**Host**

- `config/access.php`: new; `tenants`, `roles` with their permissions, `default_role`, and the list of `permissions`.
- `routes/web.php`: the dashboard gets the `tenant` middleware.
- `app/Http/Middleware/HandleInertiaRequests.php`: shares `auth.can`, the permissions of the user (11).
- `app/Support/ModuleScaffolder.php`: the generated route file shows the middleware to use.

**Database, in `Identity/database`**

- `create_tenants_table`: adds the one tenant when `access.tenants` is false.
- `create_memberships_table`: gives existing users the default role in the single shape (5).
- `create_invitations_table`, `add_is_superadmin_to_users_table`.
- Factories for `Tenant`, `Membership`, and `Invitation`. `UserFactory` makes every user a `member` in the single shape, so the existing tests stay as they are, and gets the states `superadmin()`, `memberOf()`, and `withoutTenant()`.

**Backend, in `Identity/src`**

- `Models/Tenant.php`, `Membership.php`, `Invitation.php`: new. `User.php`: `memberships()`, and `is_superadmin` hidden and false by default.
- `Support/AccessRules.php`: new; the only reader of `config/access.php`. It answers which permissions a role has, and whether a user may give a role (18).
- `Support/TenantContext.php`: new; the only place that knows the current tenant and the role in it.
- `Support/LastAdminGuard.php`: new; locks the rows involved and refuses to remove the last superadmin or the last admin of a tenant (16, 21).
- `Http/Middleware/ResolveTenant.php`: new; runs in the `web` group and never blocks. `RequireTenant.php`: new; the `tenant` alias, which shows the "no access" page.
- `Policies/MembershipPolicy.php`, `InvitationPolicy.php`: new; a record of another tenant answers 404.
- `Actions/AddMember.php`, `ChangeMemberRole.php`, `RemoveMember.php`, `SendInvitation.php`, `RegisterInvitedUser.php`, `AcceptInvitation.php`, `RemoveSuperadmin.php`, `DeleteUser.php`: new.
- `Actions/Fortify/CreateNewUser.php` and `Actions/ResolveSocialUser.php`: add the membership in the same transaction. `ResolveSocialUser` also accepts an opened invitation when registration is off (27).
- `Http/Controllers/MemberController.php`, `InvitationController.php`, `AcceptInvitationController.php`, `SuperadminController.php`, and their Form Requests: new. `ProfileController::destroy()` uses `DeleteUser`.
- `Notifications/InvitationNotification.php`: new.
- `Console/Commands/MakeSuperadminCommand.php`: new; `identity:superadmin {email}` (13).
- `Providers/IdentityServiceProvider.php`: one gate per permission, the `superadmin` gate, both middleware, the command, and the rate limiter for invitations (28).
- `Identity/routes/web.php`: the routes for users, invitations, accepting, and superadmins from the spec.

**Frontend, in `resources/js`**

- `pages/identity/users.tsx` and `no-access.tsx`, `pages/auth/accept-invitation.tsx`: new.
- `components/invite-user.tsx`, `role-select.tsx`, `superadmins.tsx`: new.
- `hooks/use-main-nav.ts`: new; one list of menu items for `app-sidebar.tsx` and `app-header.tsx`, filtered by `auth.can`.
- `components/delete-user.tsx`: shows why deleting is refused. `types/auth.ts`: `can`.

**Documentation**

- `docs/roles-and-tenants.md`: new, and listed in `docs/README.md`. In this pull request it covers roles, permissions, superadmins, and invitations.
- `docs/authentication.md`, `docs/architecture/modules.md`, `docs/best-practices.md`, `docs/getting-started.md` (first superadmin; remove "no roles/permissions model yet"), `.ai/rules/modular-monolith.md`, and both skills in the three folders.

### Pull request 2: tenants

**Host**

- `config/fortify.php`: a middleware on Fortify's routes that closes `/register` in the tenants shape (3).
- `resources/js/app.tsx`: sends the tenant of the open page with every request (32).
- `tests/Feature/TenantColumnsTest.php`: new; also holds the list of shared tables (38).
- `tests/TestCase.php`: a helper that switches the shape for one test (6).

**Identity**

- `create_tenant_entries_table`: new. `Models/TenantEntry.php`: new.
- `Contracts/CurrentTenant.php` and `Contracts/BelongsToTenant.php`: new; `TenantContext` implements the contract (35, 36).
- `Http/Middleware/RequireTenantsShape.php`: new; 404 in the single shape (2). `RequireOpenRegistration.php`: new (3). `RefuseStaleTenant.php`: new; compares the tenant of the page with the current one, on requests that change something (32).
- `UserFactory`: in the tenants shape, a user gets a tenant of their own, so tests that need "some user" pass in both shapes.
- `Support/Registration.php`: new; the only place that decides whether registration is open. Used by the middleware, `ResolveSocialUser`, and a shared `canRegister` prop.
- `Actions/Tenants/CreateTenant.php`, `EnterTenant.php`, `SuspendTenant.php`: new. `Http/Controllers/Tenants/TenantController.php`, `CurrentTenantController.php`, and their Form Requests: new.
- `Http/Middleware/RequireTenant.php`: sends a superadmin without a tenant to the tenant list, and a user with several tenants to the choice (31, 33).

**Frontend**

- `pages/identity/tenants/index.tsx`, `show.tsx`, `choose.tsx`, and `components/tenant-switcher.tsx`: new.
- `pages/auth/login.tsx`, `pages/welcome.tsx`: hide the registration link when `canRegister` is false.

**Documentation**

- `docs/getting-started.md`: choosing the shape becomes a step before `composer setup` (41). `docs/installation.md` and `README.md` point to it.
- `project-bootstrap` skill: asks "single, or provider and tenants?" and waits for the answer (41).
- The other pages and skills from requirement 42, where the tenants shape changes what they say.
- `docs/roles-and-tenants.md`: choosing the shape, separating the data of a module, and what the trait does not cover: `DB::table()`, joins, `unique` and `exists`, cache keys, and files (40).
- `.ai/rules/modular-monolith.md`: the exception for the contract and the trait. `REVIEW.md`, `boundary-reviewer`, and `security-reviewer`: the same list as a check.

### Afterwards: `example/billing`

Rebase on `main`. Billing gets `tenant_id` and the trait, a new migration makes invoice numbers unique per tenant, and `UserDirectory` only returns members of the current tenant.

## Order of work

**Pull request 1**, on a new branch from `main` that starts with the commits of this folder:

1. Configuration, migrations, models, factories, and `AccessRules`. Existing tests pass unchanged.
2. `TenantContext`, both middleware, the gates, and `auth.can`. The dashboard uses `tenant`.
3. Write the failing tests for superadmins and members, then the guard, policies, actions, and the command. Account deletion goes through the guard.
4. Write the failing tests for invitations, then sending, accepting, and the way in through Google.
5. Pages and menu, then `php artisan wayfinder:generate --with-form`.
6. Check two removals at the same moment on a real database (see Proof).
7. Docs, rules, and skills.
8. Full gate, then the `boundary-reviewer` and `security-reviewer` subagents. Fix important findings, and show the result before pushing.

**Pull request 2**, after the first is merged:

1. The contract, the trait, and the exception without a tenant, tested with a table that exists only in the test.
2. Closing registration, the 404 in the single shape, and the test that checks `tenant_id` columns.
3. Tenants: create, rename, suspend, choose, enter, leave, and the entry record.
4. Pages and the switcher, then the check for a page that was opened in another tenant.
5. Docs, rules, reviewer agents, and skills.
6. Full gate and both reviewers, as above.

Each step leaves the suite green.

## Risks

- **What could break:** every page behind `tenant`, for users without a membership. New users get one in the same transaction as their account, existing users get one in the migration, and a test covers registration by form and by Google.
- **What could break:** account deletion, which now can be refused. The existing tests for it must pass without edits.
- **What could break:** products that already use the template. Nothing changes for their users except the new `member` role, because the dashboard was open to everyone before.
- **The migrations read the setting.** A committed migration cannot change, so the first pull request already reads `access.tenants`, although the setting only becomes usable with the second. Its comment in `config/access.php` says so until then.
- **Tests share one application.** Several requests in one test reuse the same container, so a remembered tenant would hide mistakes. `ResolveTenant` therefore starts from nothing on every request.
- **Invitation mails contain names typed by users.** Laravel turns mail text into Markdown, so a name could become a link. A test sends such a name.
- **Riskiest step:** step 4 of the first pull request, because an invitation creates accounts and gives rights. All of it sits in `AcceptInvitation` and `RegisterInvitedUser`, the email always comes from the invitation and never from the form, and the security review looks at it separately.
- **Second riskiest:** step 1 of the second, the separation of data. It fails with an exception when there is no tenant, and never returns everything.
- **A product that chooses tenants inherits the tests.** A test that silently expects the single shape would fail there. Tests about one shape therefore set it themselves, and a manual check proves it.
- **Rollback:** all migrations can be reversed. Reversing them deletes roles, invitations, and the entry record.

## Proof

### Tests in pull request 1

- **Configuration:** the file is consistent (12); a role gives exactly the permissions it lists, and a second role in the same tenant is impossible (7); a permission that is not listed is refused, also for a superadmin (9); a superadmin has every listed permission but not `viewLogViewer` (8).
- **Single shape:** zero or two tenants stop with an error (4); users from before the migration become `member` (5); a new user becomes `member` by form and by Google, and is never a superadmin, also when the form sends `is_superadmin` (14, 39).
- **Next request:** a changed role and a removed membership take effect without a new login (10); the props contain the permissions and not `is_superadmin` (11).
- **Command:** verified, unverified, and unknown email (13).
- **Superadmins:** inviting and removing need a recent confirmation (15); nobody else can do it; the last one cannot be removed or delete their account (16).
- **Members:** list, invite, change, and remove, each with and without the permission (17); giving or touching a role with more rights is refused through a direct request (18); a name, email, or password sent along with a role change is ignored (19); a record of another tenant answers 404; the last admin stays, also through account deletion (21); removing a member withdraws their open invitation (20).
- **Invitations:** the database holds no usable link; expired, withdrawn, used, and replaced links fail (22); the answer is the same for known and unknown addresses (23); opening the link changes nothing (24); a new account is verified and has the invited role, and an email sent with the form is ignored (25); an existing account must log in and pass two-factor authentication; a different account is refused (26); Google with registration off works only with an opened invitation for the same email (27); the eleventh invitation within a minute is refused (28); a name with Markdown does not become a link.

### Tests in pull request 2

- **Shape:** in the single shape every tenant route answers 404 (2); in the tenants shape `/register` answers 404 and the links are gone (3).
- **Tenants:** create with the first admin, rename, suspend, activate; only for superadmins (29, 30).
- **Current tenant:** none, one, and several memberships; a user cannot enter a tenant they do not belong to; own settings stay reachable (31); a change from a page of another tenant is refused (32); a superadmin outside a tenant is sent to the list (33).
- **Entry record:** written on every entry, shown on the tenant, and kept after the account is deleted (34).
- **Separation:** reading, creating, updating, deleting, and route binding across tenants (35); no tenant throws, in a request, a command, and a job (36); a queued job and a queued notification run in their tenant, through the `database` queue (37); the column test fails for a table without `tenant_id` (38).

Both shapes run in one suite, through the helper in `tests/TestCase.php` (6).

### Commands that must pass

`composer test`, `npm run check`, `npm run types:check`, `npm run build`

### Manual checks

- **Two removals at the same moment (16, 21):** two processes remove each other's superadmin, and two admins of one tenant, on a throwaway PostgreSQL or MySQL database. Exactly one succeeds. The result is written below, and closes the open concern in the spec.
- **Browser, pull request 1:** `/users` as a superadmin and as a member, an invitation from sending to accepting, the "no access" page, and the refused account deletion. Light, dark, and mobile.
- **Browser, pull request 2:** the choice, the switcher, entering and leaving as a superadmin, and a form in one tab after switching in another.
- **Choosing tenants (1):** in a throwaway copy, edit only `config/access.php`, run `composer setup`, and run the full gate. Everything passes, because a product that chooses tenants must start with a green suite.
- **By the owner:** accepting an invitation with a real Google account.

## Changes during the build

### Pull request 1

- **`Support/Access.php` is separate from `AccessRules`.** `AccessRules` reads the file, `Access` answers what a user may do.
- **`ResolveTenant` moves to pull request 2.** With one tenant there is nothing to resolve. `TenantContext` looks it up when it is first needed, and forgets it when a tenant or a membership changes, so several requests in one test see the new situation.
- **The page for users without a role** is `pages/auth/no-access.tsx`, because it uses the login layout. It has its own route, `access.none`, so the address does not show a page that the user cannot open.
- **Extra actions:** `CreateInvitation`, shared by the mail and the command, and `MakeSuperadmin`. `Support/OpenedInvitation.php` remembers the invitation for Google login while registration is off.
- **An account that Google creates for an invited person while registration is off has no role** until they press accept, so opening the link still gives nothing.
- **`Markdown::withSecuredEncoding()` applies to every mail**, not only to invitations. The test with a name that contains a link failed without it.
- **`User::findByEmail()`** is shared by Google login and the command, because MySQL also matches lookalikes of an address.
- **`DeleteUser` is followed by `Auth::logoutCurrentDevice()`**, because `logout()` saves the deleted user again to renew the remember token.
- **`UserFactory`** has `withRole()`, `withoutRole()`, and `superadmin()`. `memberOf()` comes with the tenants. `tests/TestCase.php` got `defineRoles()`, so tests do not depend on the roles of a product.
- **Extra components:** `confirm-button.tsx` and `invitation-list.tsx`, both used more than once on the users page.

- **`two-factor-challenge.tsx` clears its title when it is left.** Before, someone with two-factor authentication came back from the login to an invitation page titled "Recovery code".
- **A refused role change or removal is shown next to the member**, not above the list, where it could be off the screen.

### Found by the reviewers

- **Fixed:** a role with more permissions needs a verified email, and the owner of an unverified address can be invited. The list shows which emails are not verified.
- **Fixed:** accepting an invitation with an unverified account removes its passkeys. The proposal to remove two-factor authentication and passkeys at every password reset of an unverified account was not followed: after stealing a session, someone could change the email, reset the password, and so get past two-factor authentication.
- **Fixed:** an open invitation cannot be replaced by someone who may not change it.
- **Fixed:** sessions are always encrypted, because the link of an invitation was readable in the `sessions` table (22). Everyone is logged out once when a product takes over this change.
- **Fixed:** sending a superadmin invitation again asks for the password (15).
- **Fixed:** three relations that nothing used are gone, and four sentences in the docs and rules were corrected.
- **Left open, with two rows in the concerns of the spec:** changing your own email without a password, and locking an owner out with two-factor authentication. Both are older than this change.

### Checked in the browser

With a throwaway SQLite database, in light, dark, and mobile: the link from `identity:superadmin`, creating the account, the users page as a superadmin and as an admin, changing a role, sending an invitation and its mail, accepting it as a new and as an existing user, with and without two-factor authentication, a link for another address, a used link, the password confirmation before removing a superadmin, and the refusals for the last superadmin, the last admin, and account deletion. A member sees no "Users" in the menu and gets a 403 at `/users`, and someone without a role gets the "no access" page. Still open for the owner: accepting an invitation with a real Google account.

### Two removals at the same moment (16, 21)

Checked on 2026-12-28 on throwaway MySQL 8.4.4 and PostgreSQL 18.4 databases. Two PHP processes started their action at the same instant, 40 times per case. In half of the rounds the first process also waited while it held the locks.

| Case                                                            | With the locks, both databases         | Without the locks, as a control |
| --------------------------------------------------------------- | -------------------------------------- | ------------------------------- |
| Two superadmins remove each other                               | One succeeds, one is refused, 40 of 40 | Both succeed, nobody left       |
| Two superadmins delete their accounts                           | The same                               | The same                        |
| One removes the other, and deletes their own account            | The same                               | The same                        |
| Two admins remove each other                                    | The same                               | The same                        |
| Two admins give each other another role                         | The same                               | The same                        |
| Two admins delete their accounts                                | The same                               | The same                        |
| One gives the other another role, and deletes their own account | The same                               | The same                        |

There were no deadlocks. Using one invitation link twice at the same moment gave one account with one role in 30 of 30 rounds. The tests in `modules/Identity/tests/Feature/Access` also pass on both databases.

### Pull request 2

- **`Support/TenantSelection.php` is separate from `TenantContext`.** The context knows the current tenant, also in a job. The selection remembers in the session which one someone chose or entered, and decides where they go without one. Superadmins have a session key of their own, so someone who becomes a superadmin does not end up in a tenant without a record.
- **`tenant` is a group of two middleware**, `RefuseStaleTenant` and `RequireTenant`, so routes keep one name in both shapes. `ResolveTenant` and `ShareIdentityProps` join the `web` group. The shared props come from Identity, because the host uses modules only through contracts.
- **Error pages forget the shared props first** (`Inertia::flushShared()` in `ErrorPage`). Otherwise the new props would ask the database for a tenant again while the database is the problem.
- **There is no `SuspendTenant` action.** Suspending is one column, changed by `TenantController::update()` like the name.
- **`Policies/TenantPolicy.php`** decides who may enter. A tenant that someone does not belong to answers 404, a suspended one 403.
- **`Support/AccessOverview.php`** lists the superadmins and invitations for both pages that show them.
- **The choice of a tenant is `pages/auth/choose-tenant.tsx`**, because it uses the login layout.
- **Sending an invitation again and withdrawing it moved out of `tenant`**, because superadmins do both from the list of tenants. The policy still decides.
- **Redirects of these middleware use status 303.** They run before Inertia, which normally turns a 302 after `PATCH` or `DELETE` into a 303.
- **The other tab learns of a switch at its next request**, not at once. A request for part of a page then loads the whole page, so data of two tenants never appears together.
- **The trait also refuses to save or delete** a record that was loaded in another tenant, not only to find it.
- **`TenantColumnsTest` also checks the models.** A table with a `tenant_id` and a model without the trait would still show everyone's records.
- **Tests that are about one organization say so** with `useSingleShape()`, so the suite passes with either value of `tenants`.

### Checked in the browser, pull request 2

With a throwaway SQLite database, in light, dark, and mobile: the choice after login, the switch in the open and in the collapsed sidebar, a form in one tab after a switch in another (refused, with a message, and nothing was stored), the back button after a switch (it loads the page of the new tenant, and the members of the previous one never appear), creating, suspending, entering, and leaving a tenant as a superadmin, the list of who entered, and what a member of a suspended tenant sees.

### Found by the reviewers, pull request 2

- **Fixed:** a tenant that a superadmin had entered stayed in the session. Someone who lost these rights and got them back, or another superadmin on a shared browser, was in that tenant without a new record (34). Two tests failed before the fix.
- **Fixed:** sending an invitation again and withdrawing it did not notice a switch in another tab. The policy refused them, but without a message (32).
- **Fixed:** `DatabaseSeeder` turned model events off, and without them the trait does not fill `tenant_id`.
- **Fixed:** the docs, the rule, and the reviewer agents did not name `updateOrInsert()`, `truncate()`, and saving without model events as ways around the trait. They also said "every module" where `Identity` is an exception.
- **Left as it is:** a member who asks for `/tenants/{id}` gets a 403 for an existing tenant and a 404 for others, so they could count the tenants. Nothing else about them is shown.
