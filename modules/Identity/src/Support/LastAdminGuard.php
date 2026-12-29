<?php

namespace Modules\Identity\Support;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;

/**
 * Keeps at least one superadmin in the product, and one admin in every tenant that has any.
 *
 * Call it inside a transaction. It locks the superadmins or admins in a fixed
 * order, so two people who remove each other at the same moment wait for each
 * other, and the second one is refused.
 */
class LastAdminGuard
{
    /**
     * @throws ValidationException
     */
    public function ensureSuperadminRemains(User $user, string $field = 'superadmin'): void
    {
        $superadmins = User::query()
            ->where('is_superadmin', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($superadmins->contains($user->id) && $superadmins->count() === 1) {
            throw ValidationException::withMessages([
                $field => __('This is the only superadmin. Make someone else a superadmin first.'),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function ensureAdminRemains(Membership $membership, string $field = 'member'): void
    {
        $admins = Membership::query()
            ->where('tenant_id', $membership->tenant_id)
            ->where('role', AccessRules::ADMIN)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($admins->contains($membership->id) && $admins->count() === 1) {
            throw ValidationException::withMessages([
                $field => __('This is the only admin. Make someone else an admin first.'),
            ]);
        }
    }
}
