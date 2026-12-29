<?php

namespace Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class InvitationNotification extends Notification
{
    public function __construct(
        private readonly string $url,
        private readonly string $role,
        private readonly string $inviterName,
        private readonly ?string $tenantName = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $product = config()->string('app.name');
        $destination = $this->tenantName === null
            ? $product
            : __(':tenant on :product', ['tenant' => $this->tenantName, 'product' => $product]);

        return (new MailMessage)
            ->subject(__('You are invited to :product', ['product' => $product]))
            ->line(__(':name invites you to :destination as :role.', [
                'name' => $this->inviterName,
                'destination' => $destination,
                'role' => Str::lower(Str::headline($this->role)),
            ]))
            ->action(__('View invitation'), $this->url)
            ->line(__('The link works once, and for 7 days.'))
            ->line(__('If you did not expect this invitation, you can ignore this email.'));
    }
}
