<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Somebody bought hosting for them. */
class GiftReceived extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @param string|null $token to choose a password, when the account was made for this */
    public function __construct(private readonly string $giver, private readonly string $plans, private readonly ?string $token)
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
        return EmailTemplates::mail($this->token === null ? 'gift_received' : 'gift_received_new', [
            'name' => $notifiable->name,
            'giver' => $this->giver,
            'plans' => $this->plans,
            'minutes' => (string) config('auth.passwords.users.expire'),
        ], $this->token === null
            ? ['Open your hosting', route('services.index')]
            : ['Choose your password', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email])]);
    }
}
