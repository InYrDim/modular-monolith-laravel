<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;
use Modules\Identity\Support\LastAdminGuard;

class RemoveMember
{
    public function __construct(private readonly LastAdminGuard $guard) {}

    /**
     * End someone's access. Their account and the records they made stay.
     */
    public function handle(User $actor, Membership $membership): void
    {
        DB::transaction(function () use ($actor, $membership): void {
            $this->guard->ensureAdminRemains($membership);

            // Read again, because someone else may have changed the role meanwhile.
            $membership = Membership::query()->with('user')->lockForUpdate()->findOrFail($membership->id);

            Gate::forUser($actor)->authorize('delete', $membership);

            // An older invitation would let them straight back in.
            Invitation::query()
                ->where('tenant_id', $membership->tenant_id)
                ->where('email', Str::lower($membership->user->email))
                ->delete();

            $membership->delete();
        });
    }
}
