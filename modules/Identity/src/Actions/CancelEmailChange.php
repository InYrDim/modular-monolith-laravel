<?php

namespace Modules\Identity\Actions;

use Modules\Identity\Models\User;

class CancelEmailChange
{
    /**
     * Keep the current email, so the link that was sent to the new address stops working.
     *
     * A new password does this too, because someone else may have asked for the change.
     */
    public function handle(User $user): void
    {
        // Written without looking at the model, because it may not know about the change yet.
        User::query()->whereKey($user->id)->update(['pending_email' => null]);
    }
}
