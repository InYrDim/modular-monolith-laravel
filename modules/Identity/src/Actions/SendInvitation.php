<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\InvitationNotification;

class SendInvitation
{
    public function __construct(private readonly CreateInvitation $createInvitation) {}

    /**
     * Invite someone by email, or send an existing invitation again with a new link.
     */
    public function handle(?int $tenantId, string $email, string $role, User $inviter): void
    {
        $url = $this->createInvitation->handle($tenantId, $email, $role, $inviter);

        Notification::route('mail', $email)->notify(new InvitationNotification($url, $role, $inviter->name));
    }
}
