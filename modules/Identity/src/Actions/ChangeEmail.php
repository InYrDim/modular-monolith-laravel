<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\ConfirmEmailChangeNotification;

class ChangeEmail
{
    /**
     * Change the email of a user, or send a link to the new address first.
     *
     * A verified email stays until the link is opened. Otherwise an account with
     * two-factor authentication could move to an address of someone else, and keep
     * its owner out after a password reset. For the same reason, an account that was
     * secured before that needed a verified email waits for the link too.
     *
     * @return bool whether the email changed at once
     */
    public function handle(User $user, string $email): bool
    {
        $changed = DB::transaction(function () use ($user, $email): bool {
            // Read again, because the current email may have been verified meanwhile.
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            $isSecured = $user->hasEnabledTwoFactorAuthentication() || $user->passkeys()->exists();

            if (! $user->hasVerifiedEmail() && ! $isSecured) {
                $user->forceFill(['email' => $email, 'pending_email' => null])->save();

                return true;
            }

            $user->forceFill(['pending_email' => $email])->save();

            return false;
        });

        if (! $changed) {
            Notification::route('mail', $email)->notify(new ConfirmEmailChangeNotification($user->id));
        }

        return $changed;
    }
}
