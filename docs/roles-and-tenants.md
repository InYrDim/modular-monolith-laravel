# Roles and tenants

Who may do what. Roles and permissions are defined in `config/access.php`, checked with Laravel's own `can`, and managed in the browser at `/users`. There is no package behind it.

| Word       | Meaning                                                                                                                     |
| ---------- | --------------------------------------------------------------------------------------------------------------------------- |
| Permission | One thing a user may do, such as `users.manage`                                                                             |
| Role       | A name with a list of permissions. A user has one role, or none                                                             |
| Superadmin | Above every role. Has every permission in the file, whatever their role is                                                  |
| Tenant     | The organization that a role belongs to. For now a product has one, created by the first migration, and nobody sees it      |
| Membership | The record that gives a user a role in a tenant. Without one, a user can log in and change their own settings, but not more |

**Tenants are not finished.** The setting `tenants` in `config/access.php` prepares for products that serve several organizations. The pages and the separation of data do not exist yet, so leave it on `false`.

## Where the code lives

| Concern                                       | Location                                                            |
| --------------------------------------------- | ------------------------------------------------------------------- |
| Roles, permissions, role of new users         | `config/access.php`                                                 |
| Gates, the `tenant` middleware, rate limiters | `modules/Identity/src/Providers/IdentityServiceProvider.php`        |
| What a user may do                            | `modules/Identity/src/Support/Access.php`                           |
| The current tenant and the role in it         | `modules/Identity/src/Support/TenantContext.php`                    |
| Keeping the last superadmin and admin         | `modules/Identity/src/Support/LastAdminGuard.php`                   |
| Changing roles, inviting, accepting           | `modules/Identity/src/Actions/`                                     |
| Who may change which record                   | `modules/Identity/src/Policies/`                                    |
| Pages                                         | `resources/js/pages/identity/users.tsx`, `resources/js/pages/auth/` |
| Menu                                          | `resources/js/hooks/use-main-nav.ts`                                |
| Tests                                         | `modules/Identity/tests/Feature/Access/`                            |

## Make the first superadmin

```bash
php artisan identity:superadmin you@example.com
```

- **No account yet:** the command prints a link. Open it, choose a name and a password, and the account is a verified superadmin.
- **An account with a verified email:** it becomes a superadmin at once.
- **An account with an unverified email:** refused, because anyone can register an address they do not own.

After that, superadmins invite each other at `/users`. No form, registration, or Google login can make someone a superadmin. Recommend two-factor authentication to them: a superadmin account opens everything.

## Add a role

Out of the box there is one role, `member`, without permissions. Only superadmins can manage users until you add a role for it:

```php
'roles' => [
    'member' => [],
    'admin' => ['users.view', 'users.manage'],
],
```

The users page offers the new role at once. On a server, the change arrives with the next deployment.

- `admin` is a special name: once someone has this role, the last one cannot be removed, demoted, or delete their account.
- `default_role` is the role of people who register themselves. Keep it without powerful permissions while registration is open.
- Before you rename or delete a role, give its members another one. A role that is no longer in the file has no permissions, and stays visible on the users page.

## Add a permission

1. Add its name to `permissions` in `config/access.php`, as `<area>.<action>`: `invoices.send`.
2. Add it to the roles that should have it. Superadmins have it automatically.
3. Check it, as shown below.

A permission that is not in the file is refused for everyone, superadmins included. `AccessRulesTest` fails when a role lists a permission that does not exist.

## Protect a page

```php
Route::middleware(['auth', 'verified', 'tenant'])->group(function () {
    Route::get('invoices', [InvoiceController::class, 'index'])
        ->middleware('can:invoices.view')
        ->name('invoices.index');
});
```

- `tenant` stops users without a role, and sends them to a page that says so. Use it on every page of the product. Leave it off only for things that belong to the user alone, such as `/settings`.
- `can:invoices.view` stops users whose role lacks the permission.

A rule about a record belongs in its policy, together with the permission:

```php
public function update(User $user, Invoice $invoice): bool
{
    return $invoice->status === InvoiceStatus::Draft && $user->can('invoices.send');
}
```

In a module, type `$user` as `Illuminate\Foundation\Auth\User`; `Modules\Identity\Models\User` is private to `Identity`. Superadmins go through policies too. There is no `Gate::before`, so "a paid invoice cannot change" also holds for them, and `/log-viewer` does not open for them.

In React, hide what the server would refuse:

```tsx
const { can } = usePage().props.auth;

{
    can.includes('invoices.send') && <Button>Send</Button>;
}
```

For a menu item, set `permission` in `resources/js/hooks/use-main-nav.ts`. Hiding is only for comfort; the server check is what protects.

For something only superadmins may do, use `can:superadmin`, with `RequirePassword` when it is sensitive.

## Manage users

`/users` needs `users.view` to open and `users.manage` to change something. The server enforces these rules, also when someone bypasses the page:

- Nobody can give a role that has a permission they lack, or change or remove someone who has such a role.
- Nobody gets a role with more permissions while their email is not verified, because anyone can register an address they do not own. Invite that address instead: only its owner can accept.
- Nobody can change the name, email, or password of someone else.
- Removing a user takes away their role, not their account. The records they made stay.
- The last superadmin and the last `admin` stay, also when two of them remove each other at the same moment.
- A change takes effect at the next request of the user. They do not have to log in again.
- Inviting or removing a superadmin, and sending such an invitation again, asks for the password, at most once per three hours.

## Invitations

An invitation goes to one email address, for one role. It works once, for 7 days, and can be sent again or withdrawn. Sending it again replaces the link.

- **The invited person has no account:** they choose a name and a password, or continue with Google. Their email counts as verified. This also works when [registration is closed](authentication.md#close-registration).
- **They have an account:** they log in first, including two-factor authentication, and then accept. Someone who is logged in with another email address is refused.
- **They already have a role:** accepting gives them the invited one.
- **Someone else registered their address first:** they use "Forgot password" and then accept. That ends the sessions of the other person, and removes their password, Google link, and passkeys.

Opening the link changes nothing, because mail scanners open links too. The database stores only a hash of the link, so nobody can read it there. For the same reason sessions are always encrypted (`config/session.php`), and the mail is sent during the request and not through the queue, whose table would contain the link.

The page that invites gives the same answer whether or not the address has an account. A user can send 10 invitations per minute.

## Testing

`User::factory()->create()` makes a verified user with the default role, as registering does.

| Need                                    | Use                                                  |
| --------------------------------------- | ---------------------------------------------------- |
| Superadmin                              | `User::factory()->superadmin()->create()`            |
| User with another role                  | `User::factory()->withRole('admin')->create()`       |
| User without a role                     | `User::factory()->withoutRole()->create()`           |
| Roles that do not depend on the product | `$this->defineRoles()`                               |
| Open invitation with a known link       | `Invitation::factory()->withToken($token)->create()` |

`defineRoles()` gives `member`, `viewer`, `manager`, and `admin`. Test each protected page with a role that has the permission and with one that lacks it.

SQLite ignores row locks. If you change `LastAdminGuard` or an action that uses it, check two removals at the same moment on MySQL or PostgreSQL.
