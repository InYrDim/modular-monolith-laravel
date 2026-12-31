# Spec: Roles and permissions, for a single organization or for provider and tenants (from intent.md 2026-12-27)

Status: accepted. Approved by: inyrdim

In this document, **single** and **tenants** are the two shapes. A **member** is a user who belongs to a tenant, whatever their role. In the single shape the whole product is one tenant that nobody sees, so "the tenant" also covers that shape.

## Requirements

**Choosing the shape**

1. The shape is one setting in `config/access.php`, and single is the default. Choosing tenants means editing that file only: no page, route, or migration changes.
2. In the single shape, every address that belongs to tenants returns 404, and no page or menu mentions tenants.
3. The tenants shape counts as registration being off: `/register` returns 404, and the login and welcome pages show no link to it.
4. When the single shape finds no tenant, or more than one, it stops with an error and never picks one.
5. When the migrations run in the single shape on a database that already has users, those users become `member`.
6. One run of the test suite covers both shapes.

**Roles and permissions**

7. Roles and permissions are defined in `config/access.php`. Each role lists its permissions. A member has exactly one role in a tenant.
8. A superadmin has every permission in that file. Rules about the state of a record, such as "a paid invoice cannot change", still apply to them.
9. A permission that is not in the file is refused for everyone, superadmins included.
10. When a role changes, a member is removed, or a tenant is suspended, the next request of the affected user follows the new situation. They do not have to log in again.
11. A page only shows the menu items and buttons that the user may use. The server checks the permission again on every request.
12. The test suite fails when a role lists an unknown permission, or when the tenants shape has no `admin` role that can manage users.

**Superadmins**

13. `php artisan identity:superadmin {email}` makes an existing user with a verified email a superadmin. For an unknown email it prints an invitation link. For an unverified email it changes nothing and explains why.
14. Nobody becomes superadmin in any other way than that command or an invitation from a superadmin. Registering, logging in with Google, and editing a profile never do it.
15. Inviting and removing a superadmin requires a recent password confirmation.
16. The last superadmin cannot be removed and cannot delete their account. This also holds when two superadmins remove each other at the same moment.

**Users and invitations**

17. Someone with `users.view` sees the members of the current tenant with their roles, and the open invitations. With `users.manage` they can invite, change a role, and remove a member.
18. Nobody can give a role that has a permission they lack, or change or remove a member who has such a role. The server refuses it even when the page is bypassed.
19. Nobody can change the name, email, or password of someone else, because that account may be used in another tenant too.
20. Removing a member ends their access to the tenant. Their account and the records they made stay. Open invitations to that tenant for their email are withdrawn.
21. A tenant that has an admin always keeps one. Removing the last admin, giving them another role, and deleting their account are refused with a message that says what to do first. This also holds for two changes at the same moment.
22. An invitation goes to one email address, for one role, and expires after 7 days. It can be sent again or withdrawn, and it works once. The database only stores a hash of the link.
23. The inviter gets the same answer whether or not the address already has an account.
24. Opening the link changes nothing. The invited person has to press a button to accept.
25. An invited person without an account chooses a name and a password, or continues with Google. Their email counts as verified, because the link was sent there.
26. An invited person with an account logs in first, including two-factor authentication when it is on. Someone logged in with a different email is refused. If they already belong to the tenant, they get the invited role, unless requirement 21 forbids it.
27. When registration is off, Google creates an account only for someone who opened a valid invitation in the same browser, for the same verified email.
28. A user can send 10 invitations per minute.

**Tenants (tenants shape only)**

29. A superadmin creates a tenant with a name and the email of its first admin, who receives an invitation. Until that person accepts, the tenant is shown as waiting for its admin.
30. A superadmin can rename a tenant, suspend it, and activate it again. Members of a suspended tenant see a page that says so, and nothing else of that tenant.
31. After login, someone who belongs to one tenant is in that tenant. Someone who belongs to several chooses one, and can switch from the menu. Someone who belongs to none sees a page that says so. Their own settings stay reachable in every case.
32. After a switch, no page of the previous tenant is shown again from the browser's memory. A form that was opened in one tenant is refused when the user has moved to another tenant in a second tab.
33. Outside a tenant, a superadmin reaches the list of tenants, the other superadmins, and their own settings. Pages with data of a tenant send them to that list.
34. When a superadmin enters a tenant, the system records who, which tenant, and when. The record is shown on the page of that tenant, cannot be changed in the browser, and survives the deletion of the superadmin's account.

**Separation of data (tenants shape)**

35. A module model that uses the `BelongsToTenant` trait only finds records of the current tenant, and stores new records under it. An address with the ID of a record in another tenant returns 404.
36. When there is no current tenant, using such a model throws an exception. It never returns the records of all tenants.
37. A queued job, mail, or notification works in the tenant where it was started.
38. The test suite fails when a table of a business module has no `tenant_id`, unless the table is listed as shared by all tenants.

**Unchanged**

39. Login, Google login, two-factor authentication, passkeys, password reset, and password confirmation keep their behavior in both shapes. In the single shape, registration does too, and new users become `member`.

**Documentation**

40. A new page, `docs/roles-and-tenants.md`, explains how to choose the shape, add a role or permission, protect a page, and separate the data of a module. It says what the trait does not cover.
41. `composer setup` runs the first migration, so `docs/getting-started.md` puts the choice of the shape before that command. The `project-bootstrap` skill asks "single, or provider and tenants?" and does not continue without an answer.
42. `docs/getting-started.md`, `docs/authentication.md`, `docs/architecture/modules.md`, `docs/best-practices.md`, `.ai/rules/modular-monolith.md`, `REVIEW.md`, the reviewer agents, and the `modular-monolith-guide` and `project-bootstrap` skills match the new behavior.

## Out of scope

- An address per tenant (`acme.example.com`), and a database per tenant.
- Creating or editing roles in the browser, several roles per member, and permissions for one person.
- Deleting a tenant with all its data. Each module owns part of that data, so this needs an event that modules listen to.
- Letting users create a tenant themselves, plans, and payment.
- Logging in as another user, and a log of every change.
- Work that runs for every tenant on a schedule. The contract for it is added with the first module that needs it.
- Moving a product from single to tenants after launch.

## Design

### Package or Laravel itself

**Recommendation: no package.** The intent fixes roles in code, and that removes the main reason for `spatie/laravel-permission`.

|                            | Laravel itself                                                 | `spatie/laravel-permission` 8.6                                                        |
| -------------------------- | -------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Where roles are defined    | `config/access.php`, as the intent asks                        | Database tables, filled from code on every deployment and in every test                |
| A role per tenant          | One column on the membership, which is needed anyway           | Its "teams" option, which must be on before the first migration                        |
| Superadmin in every tenant | One column on the user                                         | A role has to be assigned in each tenant separately, or a workaround outside the roles |
| Current tenant             | One place, used for roles and for data                         | A second one inside the package, which must be kept equal to ours                      |
| Added to the project       | No package, no extra tables for roles                          | Two packages, five tables, and a cache to clear when roles change                      |
| Missing                    | Roles made in the browser, several roles, personal permissions | Nothing of these                                                                       |

Modules check permissions with Laravel's own `can`, which the package also supports. A product that later wants roles made in the browser can add the package without changing its modules.

The team variant of Laravel's starter kits was considered too. It gives every new user a team of their own and puts the team in the address, which is a different product shape from this one.

### One way of working for both shapes

**Recommendation: both shapes on `main`, with one code path.** The single shape has exactly one tenant, created by the migration and never shown. Members, roles, invitations, and permission checks are then the same code in both shapes, and the setting only decides whether the tenant pages exist.

The alternative is a role column on `users` for single and a membership table for tenants. It saves one table row, but every page, invitation, and permission check would exist twice.

For modules the difference is one column and one trait:

- **Tenants:** each table has `tenant_id`, and each model uses `BelongsToTenant`.
- **Single:** neither is needed. A product that expects tenants later can add both from the start, because they also work in this shape.

### Parts

- **Home:** `modules/Identity`. A role belongs to a user in a tenant, so a separate tenant module would have to be asked on every permission check, and `Identity` may not depend on another module.
- **Configuration:** a new `config/access.php` in the host with `tenants` (false), `roles` (`member`, with `admin` ready to uncomment), the role for people who register, and `permissions`. It belongs to the host because it names the permissions of every module. The shape is not an environment variable, because it must be the same everywhere. Two permissions exist from the start, `users.view` and `users.manage`. In the single shape only the superadmin has them.
- **Data:** all in Identity, in new migrations.
    - `tenants`: `name`, `suspended_at`. The migration adds the one tenant of the single shape.
    - `memberships`: `tenant_id`, `user_id`, `role`. Unique on `tenant_id` + `user_id`. Removed with the user.
    - `invitations`: `tenant_id` (empty for a superadmin), `email`, `role`, `token_hash`, `invited_by`, `expires_at`. An invitation is deleted when it is accepted or withdrawn.
    - `tenant_entries`: `tenant_id`, `user_id` (emptied when the user is deleted), `user_email`, `entered_at`.
    - `users.is_superadmin`: false by default, not fillable, and hidden from the props.
- **Current tenant:** on every request of a logged-in user, a middleware reads it from the session, checks the membership in the database, and stores it as hidden data in Laravel's `Context`, which travels with queued jobs by itself. It runs before route model binding. A second middleware, `tenant`, stops users who have no tenant. Module routes use `['auth', 'verified', 'tenant']` in both shapes, and `make:module` puts that in the example of a new route file.
- **Cross-module:** `Modules\Identity\Contracts\CurrentTenant` with one method, `id()`, and the `BelongsToTenant` trait next to it. The first module to use them is `Billing` on `example/billing`, right after this change. See the open concern about `main`.
- **HTTP/UI:** pages in `resources/js/pages/identity/`, except the invitation page, which uses the login layout.
    - Users: `users.index`, `users.update`, `users.destroy`, `invitations.store`, `invitations.resend`, `invitations.destroy`.
    - Accepting: `invitations.show`, `invitations.accept`.
    - Superadmins: `superadmins.store`, `superadmins.destroy`. They are a section of the users page in the single shape and of the tenant list in the tenants shape, visible to superadmins only.
    - Tenants: `tenants.index`, `tenants.store`, `tenants.show`, `tenants.update`, `tenants.choose`, `tenants.enter`, `tenants.leave`. The routes always exist, so pages can import them, and a middleware answers 404 in the single shape. Google login works the same way when it is off.
    - Shared props: the permissions of the user for menus and, in the tenants shape, the name of the tenant.
- **Authorization:** each permission in the file becomes a Laravel gate, used as `can:users.manage` on a route or `$user->can()` in a policy. There is no `Gate::before`, so a superadmin gets the permissions in the file and nothing else. `viewLogViewer` therefore stays as it is. Pages for superadmins use a separate `superadmin` gate. Requirements 16, 18, and 21 are checked in the actions, inside a transaction that locks the rows involved.
- **Dependency:** none.
- **Delivery:** two pull requests, so that each can be reviewed. The first has the data, roles, users, and invitations, and makes the single shape complete. The second has the tenant pages, the separation of data, and the entry record. `example/billing` follows after that.

## Concerns (mandatory)

| Area       | Concern                                                                                                                                                                                                                   | Owner   | Resolution                                                                                                                                                                                                  |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Data       | The package or Laravel itself for roles                                                                                                                                                                                   | inyrdim | Resolved: Laravel itself, for the reasons above. A product that lets customers make their own roles can add the package                                                                                     |
| Boundaries | The project rule forbids a contract that no module uses. On `main` nothing uses `CurrentTenant` and `BelongsToTenant` yet, but without them each product writes the separation of data itself, where a mistake leaks data | inyrdim | Accepted: this is the one exception, including a trait among the contracts. It is written into `.ai/rules/modular-monolith.md`, and the trait is tested on `main` with a table that exists only in the test |
| Security   | The trait covers Eloquent queries only. `DB::table()`, joins, and the `unique` and `exists` validation rules see all tenants                                                                                              | inyrdim | Accepted: documented with examples, and part of `REVIEW.md` and the reviewer agents. No test can prove that nobody forgets it                                                                               |
| Security   | Cache keys, uploaded files, and exports are not separated automatically                                                                                                                                                   | inyrdim | Accepted: the same as above, with the rule that the tenant ID is part of every cache key and storage path                                                                                                   |
| Security   | A stolen superadmin account opens every tenant                                                                                                                                                                            | inyrdim | Accepted: the docs recommend two-factor authentication, and it is not enforced yet. Requirement 15 asks for the password before the most sensitive actions                                                  |
| Ops        | Tests run on SQLite, which ignores row locks, so they do not prove the "same moment" part of requirements 16 and 21                                                                                                       | inyrdim | Resolved: checked by hand on MySQL 8.4 and PostgreSQL 18. The result is in the plan, under "Changes during the build"                                                                                       |
| Security   | Someone registers with the email of a future superadmin and waits for the command                                                                                                                                         | inyrdim | Resolved: requirement 13 refuses unverified emails                                                                                                                                                          |
| Security   | A tenant admin gives themselves or a friend more rights                                                                                                                                                                   | inyrdim | Resolved: requirement 18, with tests that bypass the page                                                                                                                                                   |
| Security   | Someone registers the address of a person who is invited or promoted later, and gets their rights                                                                                                                         | inyrdim | Resolved during the build: more permissions need a verified email, the owner of the address can still be invited, and accepting removes older passkeys                                                      |
| Security   | Changing your own email needs no password, so a stolen session of an account without two-factor authentication can become a takeover, which gets around requirement 15                                                    | inyrdim | **Open**: older than this change, and requirement 39 leaves the profile page as it is. Proposed as a change of its own                                                                                      |
| Security   | Someone who registers a foreign address can also turn on two-factor authentication there, which locks its owner out after a password reset                                                                                | inyrdim | **Open**: older than this change. Removing two-factor authentication on a reset would weaken it for everyone, so this belongs to the same separate change                                                   |
| Security   | An admin invites a private address just before being removed                                                                                                                                                              | inyrdim | Accepted: open invitations are listed with the sender, and can be withdrawn                                                                                                                                 |
| Security   | Mail scanners open links in emails and would accept invitations                                                                                                                                                           | inyrdim | Resolved: requirement 24                                                                                                                                                                                    |
| Security   | The invitation page shows whether the invited address has an account                                                                                                                                                      | inyrdim | Accepted: only someone with the link sees it                                                                                                                                                                |
| Security   | A superadmin could read the logs on a server, which contain data of tenants without an entry in the record                                                                                                                | inyrdim | Resolved: the superadmin does not pass `viewLogViewer`. Opening it stays a decision of the product                                                                                                          |
| UX         | The current tenant is in the session, so two tabs share it. An address per tenant would avoid that, but it would make every module route differ between the shapes                                                        | inyrdim | Resolved: requirement 32                                                                                                                                                                                    |
| UX         | A person who works for two tenants gets the tenant choice after each login                                                                                                                                                | inyrdim | Accepted: it is one click, and it prevents work in the wrong tenant                                                                                                                                         |
| UX         | Someone runs `composer setup` without knowing that there is a choice, and gets the single shape                                                                                                                           | inyrdim | Resolved: requirement 41. While there is no real data, changing the file and running `php artisan migrate:fresh` is enough                                                                                  |
| Data       | Changing the setting on a product that already has data                                                                                                                                                                   | inyrdim | Resolved: requirement 4 stops the single shape when there are several tenants. The other direction is out of scope and documented                                                                           |
| Data       | On `example/billing`, invoice numbers are unique across all tenants, and `UserDirectory` finds users of every tenant                                                                                                      | inyrdim | Resolved: both change on that branch with a new migration, when it starts to use the contract                                                                                                               |
| Boundaries | `Identity` grows from login to login, members, and tenants                                                                                                                                                                | inyrdim | Accepted: they are read together on every request. Tenant code gets its own namespace inside the module, so that it can be split off later                                                                  |
| Ops        | A tenant admin can make the product send mail to any address                                                                                                                                                              | inyrdim | Resolved: requirement 28. The mail contains the names of the tenant and the sender as plain text only                                                                                                       |
| Security   | On plain `http` with a name other than `localhost`, browsers cannot encrypt the pages they remember, so the back button can show a page of the previous tenant after a switch                                             | inyrdim | Accepted: production uses `https`, and it is documented. The server refuses changes from such a page in every case                                                                                          |
| Ops        | Suspending a tenant closes its pages, but queued jobs, scheduled commands, and webhooks keep running                                                                                                                      | inyrdim | Accepted: documented. What should stop differs per product                                                                                                                                                  |
