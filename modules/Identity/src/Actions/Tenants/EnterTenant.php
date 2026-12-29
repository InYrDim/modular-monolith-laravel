<?php

namespace Modules\Identity\Actions\Tenants;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\TenantEntry;
use Modules\Identity\Models\User;
use Modules\Identity\Support\TenantSelection;

/**
 * Lets a user work in a tenant. The only place that does, so every superadmin is recorded.
 */
class EnterTenant
{
    public function __construct(private readonly TenantSelection $selection) {}

    /**
     * @throws AuthorizationException when the user does not belong to the tenant, or it is suspended
     */
    public function handle(User $user, Tenant $tenant): void
    {
        Gate::forUser($user)->authorize('enter', $tenant);

        if ($user->isSuperadmin()) {
            $entry = new TenantEntry;

            $entry->tenant_id = $tenant->id;
            $entry->user_id = $user->id;
            $entry->user_email = $user->email;
            $entry->entered_at = now();
            $entry->save();
        }

        $this->selection->select($user, $tenant);
    }
}
