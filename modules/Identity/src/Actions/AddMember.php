<?php

namespace Modules\Identity\Actions;

use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\TenantContext;

/**
 * Gives a user a role in a tenant.
 */
class AddMember
{
    public function __construct(
        private readonly AccessRules $rules,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * Without a tenant and a role, the user gets the default role in the current tenant.
     */
    public function handle(User $user, ?int $tenantId = null, ?string $role = null): Membership
    {
        $membership = new Membership(['role' => $role ?? $this->rules->defaultRole()]);

        $membership->tenant_id = $tenantId ?? $this->tenants->id();
        $membership->user()->associate($user);
        $membership->save();

        return $membership;
    }
}
