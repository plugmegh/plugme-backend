<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an account's owner that their email address was used to sign up again.
 */
class SignUpAttempted extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Someone tried to sign up with your email')
            ->line('Someone tried to create an account on '.config('app.name').' with this email address. You already have one, so nothing was changed.')
            ->line('If this was you, sign in instead.')
            ->action('Sign in', config('app.frontend_url').'/sign-in')
            ->line('If this was not you, ignore this email.');
    }
}
