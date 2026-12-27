<?php

namespace Modules\Identity\Actions;

use Modules\Identity\Models\User;

/**
 * Gives a user every permission. The only place that does.
 */
class MakeSuperadmin
{
    public function handle(User $user): void
    {
        $user->forceFill(['is_superadmin' => true])->save();
    }
}
