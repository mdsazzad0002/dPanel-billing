<?php

namespace App\Services\Auth;

use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Countries;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialUser;

/** Keeps what Dengrweb Accounts says about a person: picture, phone, gender and country, and follows a new name or email. */
class ProfileSync
{
    private const GENDERS = ['female', 'male', 'non_binary', 'prefer_not_to_say'];

    public function update(SocialAccount $account, SocialUser $social): void
    {
        if ($account->provider !== SocialProvider::Dengrweb || ! $social instanceof AbstractUser) {
            return;
        }
        $told = $this->read($social->getRaw());
        $this->follow($account, $told, ($social->getRaw()['email_verified'] ?? false) === true);
        $account->fill($told)->save();
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{name: string|null, email: string|null, avatar: string|null, phone: string|null, gender: string|null, country: string|null}
     */
    private function read(array $raw): array
    {
        $text = fn (string $key): string => is_string($raw[$key] ?? null) ? trim($raw[$key]) : '';
        $email = Str::lower($text('email'));
        $avatar = $text('avatar') ?: $text('picture');
        // As they typed it there, so nobody checked that it is theirs.
        $phone = $text('phone_number');
        $country = Str::upper($text('country'));

        return [
            'name' => Str::limit($text('name'), 250, '') ?: null,
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 255 ? $email : null,
            'avatar' => Str::startsWith($avatar, 'https://') && filter_var($avatar, FILTER_VALIDATE_URL) !== false && strlen($avatar) <= 2048 ? $avatar : null,
            'phone' => preg_match('/^\+?[0-9 ()\-]{6,20}$/D', $phone) === 1 && strlen($phone) <= 20 ? $phone : null,
            'gender' => in_array($text('gender'), self::GENDERS, true) ? $text('gender') : null,
            'country' => in_array($country, Countries::codes(), true) ? $country : null,
        ];
    }

    /**
     * A name or email that is still the one from there changes along. One that was changed here stays.
     *
     * @param  array{name: string|null, email: string|null, ...}  $told
     */
    private function follow(SocialAccount $account, array $told, bool $verified): void
    {
        $user = $account->user;
        if ($told['name'] !== null && $user->name === $account->name) {
            $user->name = $told['name'];
        }
        $user->save();

        // Staff change their address themselves, as they are never linked by it either.
        if ($told['email'] === null || ! $verified || $user->role !== UserRole::Client
            || $told['email'] === $account->email || Str::lower($user->email) !== $account->email
            || User::query()->where('email', $told['email'])->whereKeyNot($user->id)->exists()) {
            return;
        }
        try {
            $user->forceFill(['email' => $told['email'], 'email_verified_at' => now()])->save();
        } catch (UniqueConstraintViolationException) {
            $user->refresh();
        }
    }
}
