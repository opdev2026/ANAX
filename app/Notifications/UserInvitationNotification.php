<?php

namespace App\Notifications;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(private string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = Filament::getPanel('admin')->getResetPasswordUrl($this->token, $notifiable);

        return (new MailMessage)
            ->subject('You have been invited')
            ->line('An account has been created for you. Set your password to get started.')
            ->action('Set your password', $url);
    }
}
