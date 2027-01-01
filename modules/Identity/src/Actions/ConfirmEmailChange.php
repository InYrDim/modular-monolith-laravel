<?php

namespace Modules\Identity\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;

class ConfirmEmailChange
{
    /**
     * Take over the address that waits for confirmation, if the link was sent to it.
     *
     * @return bool false when the change was replaced, withdrawn, or already confirmed
     *
     * @throws UniqueConstraintViolationException when the address got an account meanwhile
     */
    public function handle(User $user, string $hash): bool
    {
        return DB::transaction(function () use ($user, $hash): bool {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->pending_email === null || ! hash_equals(sha1($user->pending_email), $hash)) {
                return false;
            }

            return $user->forceFill([
                'email' => $user->pending_email,
                'email_verified_at' => $user->freshTimestamp(),
                'pending_email' => null,
            ])->save();
        });
    }
}
