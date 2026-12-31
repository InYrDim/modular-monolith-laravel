# Roles and tenants

Who may do what, and for which organization. Roles and permissions are defined in `config/access.php`, checked with Laravel's own `can`, and managed in the browser at `/users`. There is no package behind it.

| Word       | Meaning                                                                                                                     |
| ---------- | --------------------------------------------------------------------------------------------------------------------------- |
| Permission | One thing a user may do, such as `users.manage`                                                                             |
| Role       | A name with a list of permissions. A user has one role in a tenant, or none                                                 |
| Superadmin | Above every role. Has every permission in the file, whatever their role is                                                  |
| Tenant     | The organization that a role belongs to. A product has one that nobody sees, or many                                        |
| Membership | The record that gives a user a role in a tenant. Without one, a user can log in and change their own settings, but not more |

## Choose the shape

Decide this before `composer setup`, because the first migration reads it. It is `tenants` in `config/access.php`:

| Question                 | `false`: one organization                          | `true`: provider and tenants                                                                   |
| ------------------------ | -------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Who uses the product?    | One company, school, or team                       | Several, and none may see the data of another                                                  |
| How do people get in?    | They register, or are invited                      | By invitation only. `/register` answers 404                                                    |
| Who manages users?       | Superadmins, and a role that you allow to          | The `admin` of each tenant, and superadmins                                                    |
| What do superadmins see? | The product, and the other superadmins at `/users` | The list of tenants at `/tenants`, and any tenant they enter                                   |
| What does a module add?  | Nothing                                            | A `tenant_id` and a trait, see [Separate the data of a module](#separate-the-data-of-a-module) |

For tenants, edit that one file:

```php
'tenants' => true,

'roles' => [
    'member' => [],
    'admin' => ['users.view', 'users.manage'],
],
```

`AccessRulesTest` fails while `admin` lacks one of these permissions, because nobody could manage the users of a tenant.

Changed your mind, and there is no real data yet? Edit the file and run `php artisan migrate:fresh`. With real data it is a project of its own: the records of your modules do not say which tenant they belong to. In the other direction, the product stops with an error as long as there are several tenants.

## Where the code lives

| Concern                                       | Location                                                               |
| --------------------------------------------- | ---------------------------------------------------------------------- |
| The shape, roles, permissions, default role   | `config/access.php`                                                    |
| Gates, the `tenant` middleware, rate limiters | `modules/Identity/src/Providers/IdentityServiceProvider.php`           |
| What a user may do                            | `modules/Identity/src/Support/Access.php`                              |
| The current tenant and the role in it         | `modules/Identity/src/Support/TenantContext.php`                       |
| Which tenant someone chose or entered         | `modules/Identity/src/Support/TenantSelection.php`                     |
| What modules use to separate their data       | `modules/Identity/src/Contracts/`                                      |
| Keeping the last superadmin and admin         | `modules/Identity/src/Support/LastAdminGuard.php`                      |
| Changing roles, inviting, accepting           | `modules/Identity/src/Actions/`                                        |
| Who may change which record                   | `modules/Identity/src/Policies/`                                       |
| Pages                                         | `resources/js/pages/identity/`, `resources/js/pages/auth/`             |
| Menu, and the switch between tenants          | `resources/js/hooks/use-main-nav.ts`, `components/tenant-switcher.tsx` |
| Tests                                         | `modules/Identity/tests/Feature/Access/` and `Tenants/`                |

## Make the first superadmin

```bash
php artisan identity:superadmin you@example.com
```

- **No account yet:** the command prints a link. Open it, choose a name and a password, and the account is a verified superadmin.
- **An account with a verified email:** it becomes a superadmin at once.
- **An account with an unverified email:** refused, because anyone can register an address they do not own.

After that, superadmins invite each other at `/users`, or at `/tenants` in a product with tenants. No form, registration, or Google login can make someone a superadmin. Recommend two-factor authentication to them: a superadmin account opens everything.

## Add a role

Out of the box there is one role, `member`, without permissions. In a product for one organization, only superadmins can manage users until you add a role for it:

```php
'roles' => [
    'member' => [],
    'admin' => ['users.view', 'users.manage'],
],
```

The users page offers the new role at once. On a server, the change arrives with the next deployment.

- `admin` is a special name: once someone has this role in a tenant, the last one there cannot be removed, demoted, or delete their account.
- Every tenant has the same roles. A tenant cannot make its own.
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

- `tenant` stops users without a role, and sends them to a page that says so. With tenants it also makes sure that there is a current one. Use it on every page of the product, in both shapes. Leave it off only for things that belong to the user alone, such as `/settings`.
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

## Work with tenants

This section is about products with `tenants => true`.

- **A superadmin creates a tenant** at `/tenants`, with a name and the email of its first admin, who gets an invitation. If the mail cannot be sent, no tenant is created.
- **The admin of the tenant** invites the others at `/users` and gives them roles. They see nothing of other tenants.
- **Someone in one tenant** is in it right after login. Someone in several chooses one after each login, and switches in the menu.
- **A superadmin is outside every tenant** until they enter one from the list. Inside, they have every permission. The page of the tenant shows who entered it and when, and nobody can change that list in the browser.
- **Suspending a tenant** takes the access of its members away at their next request, and deletes nothing. Superadmins can still enter it. It closes pages only: queued jobs, scheduled commands, and webhooks keep running.
- **Deleting a tenant** has no button, because every module would have to decide what happens to its records.

All tabs of a browser share the current tenant. A form that was opened in one tenant is refused after a switch in another tab, with a message. Pages of the previous tenant do not come back with the back button either. That needs `https`, or `localhost`, because browsers only encrypt the remembered pages there.

## Separate the data of a module

In a product with tenants, every table of a business module needs a `tenant_id`, and every model the trait. `Identity` is the exception, because it decides about tenants itself.

```php
Schema::create('billing_invoices', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('tenant_id');
    $table->string('number');
    $table->unique(['tenant_id', 'number']); // also the index for tenant_id
});
```

```php
use Modules\Identity\Contracts\BelongsToTenant;

class Invoice extends Model
{
    use BelongsToTenant;
}
```

- Queries only find the records of the current tenant. The address of a record in another tenant answers 404.
- A new record is stored under the current tenant, so leave `tenant_id` out of `#[Fillable]`, forms, and factories.
- Saving, incrementing, decrementing, or deleting a record of another tenant throws an exception. So does moving a record to another tenant.
- Without a current tenant, every query throws. It never returns the records of everyone.
- A queued job, mail, or notification works in the tenant where it was started.

`tests/Feature/TenantColumnsTest.php` fails when a table has no `tenant_id`, or a model does not use the trait. List a table there only when all tenants share it, such as countries.

**What the trait does not cover.** It only sees Eloquent queries on that model. Everything else asks for the tenant itself, through `Modules\Identity\Contracts\CurrentTenant`:

| Where                                                                                     | Write                                                                                                                         |
| ----------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `DB::table()` and raw SQL                                                                 | `->where('tenant_id', $tenant->id())`                                                                                         |
| A joined table                                                                            | `->where('billing_lines.tenant_id', $tenant->id())`, also when the main table has it                                          |
| `insert()`, `upsert()`, `insertOrIgnore()`                                                | `tenant_id` in every row, and in the unique columns of `upsert()`                                                             |
| `unique` and `exists` rules                                                               | `Rule::unique('billing_invoices', 'number')->where('tenant_id', $tenant->id())`                                               |
| Cache keys and locks                                                                      | `"tenants:{$tenant->id()}:billing:totals"`                                                                                    |
| Files and exports                                                                         | `"tenants/{$tenant->id()}/invoices/{$name}"`, served by a route that checks a permission                                      |
| `updateOrInsert()`, `truncate()`                                                          | Use `updateOrCreate()` and `delete()`. Laravel runs the first two without scopes, also when you call them on the model        |
| `withoutGlobalScopes()`                                                                   | Avoid it. It also removes the tenant                                                                                          |
| `saveQuietly()`, `incrementQuietly()`, `deleteQuietly()`, and the other `Quietly` methods | Use the method without `Quietly`. Without model events, a record of another tenant can be changed, moved, or deleted          |
| `withoutEvents()`, `WithoutModelEvents`, and `Event::fake()` in a test                    | Avoid them, or fake only the events you test. Without model events nothing fills or checks `tenant_id`                        |
| `update()`, `increment()`, and `decrement()` on a query                                   | Leave `tenant_id` out of the new values. The query only finds records of the current tenant, but can move them to another one |
| `select()` without `tenant_id`                                                            | Add `tenant_id` when you will change the record. Without it, nothing can tell whose record it is                              |

Get it by injection: `public function __construct(private readonly CurrentTenant $tenant) {}`. In a Form Request, type it on `rules(CurrentTenant $tenant)`.

A scheduled command or a seeder has no current tenant, so a model with the trait throws there. The contract has no way yet to work through all tenants; add it together with the first command that needs it. In `DatabaseSeeder`, call `app(TenantContext::class)->switchTo($tenant->id)` before the seeder of a module.

In a product for one organization, modules need none of this. If you expect tenants later, you can still add both from the start: they work there too.

## Manage users

`/users` needs `users.view` to open and `users.manage` to change something. The server enforces these rules, also when someone bypasses the page:

- Nobody can give a role that has a permission they lack, or change or remove someone who has such a role.
- Nobody gets a role with more permissions while their email is not verified, because anyone can register an address they do not own. Invite that address instead: only its owner can accept.
- Nobody can change the name, email, or password of someone else.
- Removing a user takes away their role, not their account. The records they made stay.
- The last superadmin and the last `admin` of a tenant stay, also when two of them remove each other at the same moment.
- A change takes effect at the next request of the user. They do not have to log in again.
- Inviting or removing a superadmin, and sending such an invitation again, asks for the password, at most once per three hours.

## Invitations

An invitation goes to one email address, for one role. It works once, for 7 days, and can be sent again or withdrawn. Sending it again replaces the link.

- **The invited person has no account:** they choose a name and a password, or continue with Google. Their email counts as verified. This also works when [registration is closed](authentication.md#close-registration).
- **They have an account:** they log in first, including two-factor authentication, and then accept. Someone who is logged in with another email address is refused.
- **They already have a role in the tenant:** accepting gives them the invited one.
- **Someone else registered their address first:** they use "Forgot password" and then accept. That ends the sessions of the other person, and removes their password, Google link, and passkeys.

Opening the link changes nothing, because mail scanners open links too. The database stores only a hash of the link, so nobody can read it there. For the same reason sessions are always encrypted (`config/session.php`), and the mail is sent during the request and not through the queue, whose table would contain the link.

The page that invites gives the same answer whether or not the address has an account. A user can send 10 invitations per minute.

## Testing

`User::factory()->create()` makes a verified user with the default role, as registering does. With tenants, that user gets a tenant of their own.

| Need                                    | Use                                                        |
| --------------------------------------- | ---------------------------------------------------------- |
| Superadmin                              | `User::factory()->superadmin()->create()`                  |
| User with another role                  | `User::factory()->withRole('admin')->create()`             |
| User without a role                     | `User::factory()->withoutRole()->create()`                 |
| User in one tenant, or in several       | `User::factory()->memberOf($acme, $globex)->create()`      |
| Records of a tenant, without a request  | `$this->workIn($acme)`, and then the factory of the module |
| Roles that do not depend on the product | `$this->defineRoles()`                                     |
| Open invitation with a known link       | `Invitation::factory()->withToken($token)->create()`       |
| A test about one of the two shapes      | `$this->useSingleShape()` or `$this->useTenantsShape()`    |

`defineRoles()` gives `member`, `viewer`, `manager`, and `admin`. Test each protected page with a role that has the permission and with one that lacks it. In a product with tenants, also open a record of another tenant and expect a 404.

The suite passes in both shapes. A test that only makes sense in one of them says so with the last helper in the table.

SQLite ignores row locks. If you change `LastAdminGuard` or an action that uses it, check two removals at the same moment on MySQL or PostgreSQL.
