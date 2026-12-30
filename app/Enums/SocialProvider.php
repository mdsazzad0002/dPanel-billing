<?php

namespace App\Enums;

enum SocialProvider: string
{
    // The order of the buttons.
    case Dengrweb = 'dengrweb';
    case Google = 'google';
    case Facebook = 'facebook';

    public function label(): string
    {
        return match ($this) {
            self::Dengrweb => 'Dengrweb Accounts',
            self::Google => 'Google',
            self::Facebook => 'Facebook',
        };
    }

    /** Its credentials are in .env; those of the others an administrator enters. */
    public function isSetInEnvironment(): bool
    {
        return $this === self::Dengrweb;
    }

    /** Facebook does not say whether it checked the address. */
    public function verifiesEmail(): bool
    {
        return $this !== self::Facebook;
    }
}
