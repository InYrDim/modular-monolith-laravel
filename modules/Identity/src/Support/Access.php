<?php

namespace Modules\Identity\Support;

use Modules\Identity\Models\User;

/**
 * Decides what a user may do in the current tenant.
 */
class Access
{
    public function __construct(
        private readonly AccessRules $rules,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * Whether the user is in a tenant, and may be there.
     */
    public function admits(User $user): bool
    {
        return $this->tenants->current() !== null
            && ($user->isSuperadmin() || $this->tenants->roleOf($user) !== null);
    }

    public function allows(User $user, string $permission): bool
    {
        return in_array($permission, $this->permissionsOf($user), true);
    }

    /**
     * Whether the user may give someone a role, or take it away.
     *
     * Nobody can hand out a permission that they do not have themselves.
     */
    public function allowsRole(User $user, string $role): bool
    {
        return array_diff($this->rules->permissionsOf($role), $this->permissionsOf($user)) === [];
    }

    /**
     * Get the roles that the user may give to someone.
     *
     * @return list<string>
     */
    public function assignableRoles(User $user): array
    {
        return array_values(array_filter(
            $this->rules->roles(),
            fn (string $role): bool => $this->allowsRole($user, $role),
        ));
    }

    /**
     * @return list<string>
     */
    private function permissionsOf(User $user): array
    {
        if ($user->isSuperadmin()) {
            return $this->rules->permissions();
        }

        $role = $this->tenants->roleOf($user);

        return $role === null ? [] : $this->rules->permissionsOf($role);
    }
}
