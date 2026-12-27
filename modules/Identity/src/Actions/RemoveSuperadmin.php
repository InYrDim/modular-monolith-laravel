<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;
use Modules\Identity\Support\LastAdminGuard;

class RemoveSuperadmin
{
    public function __construct(private readonly LastAdminGuard $guard) {}

    /**
     * Take the superadmin rights away. The account and the role of the user stay.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->guard->ensureSuperadminRemains($user);

            // An older invitation would make them a superadmin again.
            Invitation::query()
                ->whereNull('tenant_id')
                ->where('email', Str::lower($user->email))
                ->delete();

            $user->forceFill(['is_superadmin' => false])->save();
        });
    }
}
