<?php

namespace Modules\Identity\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\TenantContext;

class MembershipPolicy
{
    public function __construct(
        private readonly Access $access,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * Whether the user may give the member another role.
     */
    public function update(User $user, Membership $membership): Response
    {
        if ($membership->tenant_id !== $this->tenants->id()) {
            return Response::denyAsNotFound();
        }

        return $this->access->allows($user, 'users.manage') && $this->access->allowsRole($user, $membership->role)
            ? Response::allow()
            : Response::deny();
    }

    /**
     * Whether the user may end the access of the member.
     */
    public function delete(User $user, Membership $membership): Response
    {
        return $this->update($user, $membership);
    }
}
