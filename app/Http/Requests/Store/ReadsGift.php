<?php

namespace App\Http\Requests\Store;

use App\Services\Billing\Gift;

/** The part of a checkout that says who the hosting is for. */
trait ReadsGift
{
    /** @return array<string, list<string>> */
    protected function giftRules(): array
    {
        return [
            'is_gift' => ['nullable', 'boolean'],
            'gift_name' => ['exclude_unless:is_gift,1', 'required', 'string', 'max:255'],
            'gift_email' => ['exclude_unless:is_gift,1', 'required', 'string', 'email', 'max:255'],
        ];
    }

    public function gift(): ?Gift
    {
        return $this->boolean('is_gift') ? new Gift((string) $this->validated('gift_name'), (string) $this->validated('gift_email')) : null;
    }
}
