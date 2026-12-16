<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a wholesale applicant whether their account was approved or rejected.
 */
class CustomerAccountDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public bool $approved,
        public ?string $reason = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->approved ? 'Your wholesale account is approved' : 'Your wholesale account application');

        if ($this->approved) {
            return $message
                ->greeting('Hello,')
                ->line('Your wholesale account has been approved. You can now place orders.');
        }

        return $message
            ->greeting('Hello,')
            ->line('We could not approve your wholesale account yet.')
            ->line('Reason: '.($this->reason ?: 'Please contact us for details.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'approved' => $this->approved,
            'reason' => $this->reason,
        ];
    }
}
