<?php

namespace Modules\Identity\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\TenantContext;

class InvitationPolicy
{
    public function __construct(
        private readonly Access $access,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * Whether the user may send the invitation again.
     */
    public function update(User $user, Invitation $invitation): Response
    {
        if ($invitation->isForSuperadmin()) {
            return $user->isSuperadmin() ? Response::allow() : Response::denyAsNotFound();
        }

        if ($invitation->tenant_id !== $this->tenants->current()) {
            return Response::denyAsNotFound();
        }

        return $this->access->allows($user, 'users.manage') && $this->access->allowsRole($user, $invitation->role)
            ? Response::allow()
            : Response::deny();
    }

    /**
     * Whether the user may withdraw the invitation.
     */
    public function delete(User $user, Invitation $invitation): Response
    {
        return $this->update($user, $invitation);
    }
}
