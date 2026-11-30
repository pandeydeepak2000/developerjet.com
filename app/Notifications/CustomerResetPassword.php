<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** DeveloperJet-branded customer password reset email (replaces Laravel's default "Hello! … Regards, Laravel"). */
class CustomerResetPassword extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('Reset your DeveloperJet password')
            ->greeting('Hi '.($notifiable->name ?: 'there').',')
            ->line('We received a request to reset the password for your DeveloperJet account.')
            ->action('Reset password', $this->resetUrl($notifiable))
            ->line("This link expires in {$minutes} minutes and can be used once.")
            ->line('If you did not ask for this, you can ignore this email: your password stays the same. DeveloperJet staff will never ask for your password.')
            ->salutation('Thanks, DeveloperJet');
    }
}
