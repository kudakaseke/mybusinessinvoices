<?php

namespace App\Notifications;

use App\Models\SuperAdmin;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmSuperAdminLogin extends Notification
{
    public function __construct(public string $code) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your My Invoice Tracker super admin sign-in code')
            ->line('Enter this code on the super admin sign-in page:')
            ->line($this->code)
            ->line('This code expires in '.SuperAdmin::CONFIRMATION_MINUTES.' minutes and can be used once.')
            ->line('If you did not start this sign-in, you can ignore this email.');
    }
}
