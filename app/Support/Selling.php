<?php

namespace App\Support;

use App\Models\Setting;

/** What the administrator decided about selling, under Settings. */
final class Selling
{
    /** A customer has one package of each type, and upgrades it for more. */
    public static function onePerType(): bool
    {
        return Setting::read('one_per_type', '1') === '1';
    }

    /** Percent of the first order of a new customer, as credit for who sent them. 0 is off. */
    public static function referralPercent(): int
    {
        return (int) Setting::read('referral_percent', '0');
    }
}
