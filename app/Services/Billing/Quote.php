<?php

namespace App\Services\Billing;

use App\Enums\Currency;
use App\Models\Coupon;
use App\Models\PlanPrice;
use App\Models\TaxRate;

/** What an order costs. Tax comes on top, after the discount. */
final readonly class Quote
{
    private function __construct(
        public int $subtotal,
        public int $discount,
        public ?string $taxName,
        public int $taxRate,
        public int $tax,
        public int $total,
    ) {}

    public static function for(PlanPrice $price, ?string $country, ?Coupon $coupon = null): self
    {
        return self::of($price->amount + $price->setup_fee, $price->currency, $country, $coupon);
    }

    /**
     * @param  string|null  $country  of the customer; null when they did not say yet
     * @param  int|null  $discountable  the part that the coupon is for; null for all of it
     */
    public static function of(int $subtotal, Currency $currency, ?string $country, ?Coupon $coupon = null, ?int $discountable = null): self
    {
        $discountable ??= $subtotal;
        $discount = min($discountable, $currency->round($coupon?->discountOn($discountable) ?? 0));
        ['name' => $taxName, 'rate' => $taxRate] = TaxRate::in($country);
        $tax = $currency->round(intdiv(($subtotal - $discount) * $taxRate + 5000, 10000));

        return new self(
            $subtotal,
            $discount,
            $taxRate > 0 ? $taxName : null,
            $taxRate,
            $tax,
            $subtotal - $discount + $tax,
        );
    }
}
