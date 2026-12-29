<?php

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\LastAdminGuard;

class ChangeMemberRole
{
    public function __construct(
        private readonly Access $access,
        private readonly AccessRules $rules,
        private readonly LastAdminGuard $guard,
    ) {}

    /**
     * Give a member another role, if the actor may take the old one and give the new one.
     */
    public function handle(User $actor, Membership $membership, string $role): void
    {
        DB::transaction(function () use ($actor, $membership, $role): void {
            if ($role !== AccessRules::ADMIN) {
                $this->guard->ensureAdminRemains($membership);
            }

            // Read again, because someone else may have changed the role meanwhile.
            $membership = Membership::query()->with('user')->lockForUpdate()->findOrFail($membership->id);

            Gate::forUser($actor)->authorize('update', $membership);

            if (! $this->access->allowsRole($actor, $role)) {
                throw new AuthorizationException;
            }

            if ($this->addsPermissions($membership->role, $role) && ! $membership->user->hasVerifiedEmail()) {
                throw ValidationException::withMessages([
                    'role' => __('This person has not verified their email address, so it may belong to someone else. Send an invitation to that address instead.'),
                ]);
            }

            $membership->update(['role' => $role]);
        });
    }

    private function addsPermissions(string $from, string $to): bool
    {
        return array_diff($this->rules->permissionsOf($to), $this->rules->permissionsOf($from)) !== [];
    }
}
