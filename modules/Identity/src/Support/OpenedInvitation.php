<?php

namespace Modules\Identity\Support;

use Illuminate\Contracts\Session\Session;
use Modules\Identity\Models\Invitation;

/**
 * Remembers which invitation this browser opened.
 *
 * It lets someone create an account through a social provider while registration
 * is closed, but only for the email address that the invitation was sent to. It
 * also verifies that address, because only its owner received the link.
 */
class OpenedInvitation
{
    private const KEY = 'identity.opened_invitation';

    public function __construct(private readonly Session $session) {}

    public function remember(string $token): void
    {
        $this->session->put(self::KEY, $token);
    }

    public function isFor(string $email): bool
    {
        $token = $this->session->get(self::KEY);

        return is_string($token) && Invitation::findByToken($token)?->email === $email;
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }
}
