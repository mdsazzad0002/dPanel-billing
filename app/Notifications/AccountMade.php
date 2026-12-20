<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a customer that a reseller added: the link to choose a password. */
class AccountMade extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $token, private readonly string $reseller)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return EmailTemplates::mail('account_made', [
            'name' => $notifiable->name,
            'reseller' => $this->reseller,
            'minutes' => (string) config('auth.passwords.users.expire'),
        ], ['Choose your password', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email])]);
    }
}
