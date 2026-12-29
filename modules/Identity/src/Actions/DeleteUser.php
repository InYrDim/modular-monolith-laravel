<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Identity\Support\LastAdminGuard;

class DeleteUser
{
    public function __construct(private readonly LastAdminGuard $guard) {}

    /**
     * Delete an account, unless nobody would be left to manage the product or a tenant.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->guard->ensureSuperadminRemains($user, 'account');

            foreach ($user->memberships()->orderBy('tenant_id')->get() as $membership) {
                $this->guard->ensureAdminRemains($membership, 'account');
            }

            $user->delete();
        });
    }
}
