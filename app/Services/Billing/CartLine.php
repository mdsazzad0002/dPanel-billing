<?php

namespace App\Services\Billing;

use App\Enums\DomainAction;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Domains\DomainName;

/** One thing to order, with its price now: a plan or a domain. */
final readonly class CartLine
{
    /** @param array{os?: string, hostname?: string} $options chosen for a VPS */
    private function __construct(
        public string $id,
        public int $amount,
        public ?Plan $plan = null,
        public ?PlanPrice $price = null,
        public array $options = [],
        public ?DomainName $domain = null,
        public DomainAction $action = DomainAction::Register,
        public int $years = 1,
        public ?int $resaleAmount = null,
    ) {}

    /**
     * @param  array{os?: string, hostname?: string}  $options
     * @param  int|null  $resaleAmount  what the customer of a reseller pays them each cycle
     */
    public static function hosting(Plan $plan, PlanPrice $price, array $options = [], string $id = '', ?int $resaleAmount = null): self
    {
        return new self($id, $price->amount + $price->setup_fee, plan: $plan, price: $price, options: $options, resaleAmount: $resaleAmount);
    }

    /** @param int $amount for all years */
    public static function domain(DomainName $name, DomainAction $action, int $years, int $amount, string $id = ''): self
    {
        return new self($id, $amount, domain: $name, action: $action, years: $years);
    }

    public function title(): string
    {
        return $this->plan !== null ? $this->plan->name : (string) $this->domain?->toString();
    }

    public function isTransfer(): bool
    {
        return $this->domain !== null && $this->action === DomainAction::Transfer;
    }
}
