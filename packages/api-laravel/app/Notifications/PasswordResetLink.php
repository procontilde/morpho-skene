<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLink extends Notification
{
    use Queueable;

    public function __construct(
        public string $resetUrl,
        public int $expiresMinutes,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Reset your password')
            ->line('You are receiving this email because a password reset was requested for your account.')
            ->action('Reset password', $this->resetUrl)
            ->line("This link expires in {$this->expiresMinutes} minutes.")
            ->line('If you did not request a password reset, no action is required.');
    }
}
