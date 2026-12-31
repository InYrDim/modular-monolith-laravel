<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\InvitationNotification;
use Modules\Identity\Support\AccessRules;

class SendInvitation
{
    public function __construct(
        private readonly CreateInvitation $createInvitation,
        private readonly AccessRules $rules,
    ) {}

    /**
     * Invite someone by email, or send an existing invitation again with a new link.
     */
    public function handle(?int $tenantId, string $email, string $role, User $inviter): void
    {
        $url = $this->createInvitation->handle($tenantId, $email, $role, $inviter);

        // Without tenants, the invitation is for the product itself.
        $tenantName = $this->rules->hasTenants()
            ? Tenant::query()->whereKey($tenantId)->value('name')
            : null;

        Notification::route('mail', $email)->notify(
            new InvitationNotification($url, $role, $inviter->name, $tenantName),
        );
    }
}
