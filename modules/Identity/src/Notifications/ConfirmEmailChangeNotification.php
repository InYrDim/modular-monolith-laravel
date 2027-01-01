<?php

namespace Modules\Identity\Notifications;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Asks the owner of a new address to confirm it, before an account starts to use it.
 */
class ConfirmEmailChangeNotification extends Notification
{
    public function __construct(private readonly int $userId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(AnonymousNotifiable $notifiable): MailMessage
    {
        $minutes = config()->integer('auth.verification.expire', 60);

        $url = URL::temporarySignedRoute('email-change.confirm', now()->addMinutes($minutes), [
            'id' => $this->userId,
            'hash' => sha1($notifiable->routeNotificationFor('mail')),
        ]);

        return (new MailMessage)
            ->subject(__('Confirm your new email address'))
            ->line(__('Someone asked to use this address for their account on :product.', [
                'product' => config()->string('app.name'),
            ]))
            ->action(__('Use this address'), $url)
            ->line(__('The link works for :minutes minutes, while you are logged in to that account.', [
                'minutes' => $minutes,
            ]))
            ->line(__('If this was not you, you can ignore this email.'));
    }
}
