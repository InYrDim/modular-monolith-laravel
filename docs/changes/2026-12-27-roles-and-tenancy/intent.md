# Intent: Roles and permissions, for a single organization or for provider and tenants

Author: inyrdim. Status: accepted. Record: none

## Problem

Every user of a product built from this template can do the same things. There is no admin, no role, and no way to give someone fewer or more rights, so each product designs this from scratch, usually after its data already exists.

Products also come in two shapes, and the template only fits one of them:

- **Single:** one organization uses the product. All users belong to it.
- **Provider and tenants:** a provider runs the product for many customers. Each customer is a tenant with its own users, roles, and data.

Changing from the first shape to the second later touches almost every table and query. The choice has to be made at the start, and today the template does not ask.

## Proposed outcome

- Someone who starts a product chooses between the two shapes, by following a short page in the docs.
- In both shapes, users have roles, and roles decide which pages and actions they can use. The superadmin is above every other role:

| Role         | Single                                         | Provider and tenants                                                        |
| ------------ | ---------------------------------------------- | --------------------------------------------------------------------------- |
| `superadmin` | Can do everything, and manages users and roles | Works for the provider: can do everything, and manages the tenants          |
| `admin`      | Not included; a product can add it             | One or more in each tenant: manages the users and roles of that tenant only |
| Other roles  | Defined by the product, starting with `member` | Defined by the product, starting with `member`, and given per tenant        |

- **Provider and tenants:** apart from the superadmin, nobody sees data of a tenant they do not belong to.
- The shape that was not chosen leaves no trace for users: no page, no menu, and no reachable endpoint.
- A module is written the same way in both shapes as far as possible, so that the choice does not split the documentation and the examples in two.

## Affected users and systems

- The person who starts a product, superadmins, tenant admins, and ordinary users.
- `modules/Identity`: users, registration, login with Google, and account deletion. Inviting users is new.
- Every business module, because its records belong to a tenant in the second shape. `Billing` on `example/billing` is the first one to try it on.
- The sidebar and the settings pages, and the props that every page receives.
- `docs/getting-started.md`, `docs/authentication.md`, `docs/architecture/modules.md`, `docs/best-practices.md`, `.ai/rules/modular-monolith.md`, and the `modular-monolith-guide` and `project-bootstrap` skills.

## Constraints

- The users of a tenant must never reach the data of another tenant. This includes background jobs, cache, uploaded files, exports, and emails, not only pages.
- The product must never end up without a superadmin, or an active tenant without an admin.
- Only a superadmin can make someone else a superadmin. A tenant admin can never hand out more rights than they have, or rights in another tenant.
- Nobody becomes superadmin by accident, for example by being the first to register on a public site.
- Login, Google login, two-factor authentication, and password reset keep working as they do today, in both shapes.
- Business modules learn about users and tenants only through a contract, and `Identity` never depends on a business module.
- Committed migrations stay unchanged.
- `spatie/laravel-permission` is the candidate for roles. It supports Laravel 13. A new dependency needs explicit approval, after the spec has compared it with what Laravel offers by itself.
- `main` stays a clean template: no demo data and no example module.

## Open questions

Each question has a suggested answer, which applies if the intent is accepted without comment.

### The choice

- **When is the shape chosen?** Suggested: once, before the first migration. Changing it later is a migration project for the product, not a switch.
- **Which shape does a product get when nobody chooses?** Suggested: single, because that is what the template is today.
- **Do both shapes live on `main`?** Suggested: yes, if the unused one really leaves no trace. If the spec shows that it cannot, the second shape moves to its own branch, as `example/billing` does.

### Provider and tenants

- **How separate is the data of the tenants?** Suggested: one database, where every record names its tenant. A database per tenant separates more strictly, but every migration, backup, and report then has to run once per tenant.
- **Can one person belong to several tenants?** Suggested: yes, with a role in each and a way to switch. An email address has one account, so otherwise a person who works for two tenants needs two addresses.
- **How does a tenant start?** Suggested: a superadmin creates it and invites its first admin, who invites the others. Public registration is off in this shape.
- **How do users reach their tenant?** Suggested: everyone uses the same address and the application knows the tenant after login. An address per tenant (`acme.example.com`) can follow later.
- **How does a superadmin open the data of a tenant?** Suggested: by entering that tenant on purpose, and every entry is recorded with the person and the time. Outside a tenant, a superadmin only sees the list of tenants. This prevents a change in the wrong tenant, and the provider can show its customers who looked at their data.

### Roles

- **Which roles exist from the start?** Suggested: the ones in the table above. Products add their own below `superadmin`.
- **Can there be more than one superadmin?** Suggested: yes. With only one, a lost account locks everyone out.
- **Can a superadmin invent roles in the browser?** Suggested: no. Roles and their permissions are defined in code, where tests can check them. Superadmins and tenant admins only assign them to users.
- **Who is the first superadmin?** Suggested: someone with access to the server names them with a command.
- **Which pages are included?** Suggested: users with their roles and invitations, in both shapes, and a list of tenants for the superadmin in the second.
