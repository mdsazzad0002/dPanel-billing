<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Str;

/** Who hosting is bought for. The buyer pays the first time and has no access to it. */
final readonly class Gift
{
    public string $email;

    public function __construct(public string $name, string $email)
    {
        $this->email = Str::lower(trim($email));
    }

    public function account(): ?User
    {
        return User::query()->where('email', $this->email)->first();
    }
}
