<?php

namespace Modules\Identity\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Support\TenantContext;

class TenantPolicy
{
    public function __construct(private readonly TenantContext $tenants) {}

    /**
     * Whether the user may work in the tenant.
     */
    public function enter(User $user, Tenant $tenant): Response
    {
        if ($user->isSuperadmin()) {
            return Response::allow();
        }

        if (! $this->tenants->tenantsOf($user)->contains('id', $tenant->id)) {
            return Response::denyAsNotFound();
        }

        return $tenant->isSuspended() ? Response::deny() : Response::allow();
    }
}
