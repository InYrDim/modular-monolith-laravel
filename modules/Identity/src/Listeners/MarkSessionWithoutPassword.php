<?php

namespace Modules\Identity\Listeners;

use Illuminate\Auth\Events\Login;
use Modules\Identity\Models\User;

/**
 * Lets a first password end the sessions that were started without one.
 *
 * AuthenticateSession skips users without a password, and later accepts the first
 * password it sees as the one the session started with. This marker matches no
 * password, so those sessions are logged out as soon as the user has one.
 */
class MarkSessionWithoutPassword
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User && ! $event->user->hasPassword()) {
            session()->put("password_hash_{$event->guard}", 'no-password');
        }
    }
}
