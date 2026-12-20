<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;

/** Orders one plan at once, without the cart. */
class OrderPlacer
{
    public function __construct(private readonly CartOrderer $orders) {}

    /**
     * @param  int  $expectedTotal  what the customer saw when they agreed
     * @param  array<string, string|null>  $details  billing details
     * @param  array{os?: string, hostname?: string}  $options  chosen for a VPS
     */
    public function place(User $user, Plan $plan, PlanPrice $price, ?string $couponCode, int $expectedTotal, array $details, array $options = [], ?Gift $gift = null): Invoice
    {
        return $this->orders->place($user, [CartLine::hosting($plan, $price, $options)], $price->currency, $couponCode, $expectedTotal, $details, gift: $gift);
    }
}
