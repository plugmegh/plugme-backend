<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Laravel's signed confirmation link, sent through the queue. The person's name
 * is left out, because anyone can sign up with someone else's address.
 */
class ConfirmEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your email address')
            ->line('Someone used this email address to create an account on '.config('app.name').'.')
            ->line('If this was you, confirm the address. The link works for 24 hours.')
            ->action('Confirm email address', $url)
            ->line('If this was not you, ignore this email.');
    }
}
