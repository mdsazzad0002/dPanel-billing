<?php

namespace App\Services\Billing;

use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\Services\Domains\DomainName;
use App\Services\Domains\DomainSearch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Makes one order, with one invoice, of one or more plans and domains. */
class CartOrderer
{
    public function __construct(private readonly ServerPicker $servers, private readonly InvoiceMaker $invoices, private readonly DomainSearch $search, private readonly HostingTypes $types) {}

    /**
     * What it all costs. A coupon is only for the hosting in it.
     *
     * @param  list<CartLine>  $lines
     */
    public static function quote(array $lines, Currency $currency, ?string $country, ?Coupon $coupon = null): Quote
    {
        $hosting = array_filter($lines, fn (CartLine $line) => $line->plan !== null);

        return Quote::of(array_sum(array_column($lines, 'amount')), $currency, $country, $coupon, array_sum(array_column($hosting, 'amount')));
    }

    /**
     * @param  list<CartLine>  $lines  priced in this currency
     * @param  int  $expectedTotal  what the customer saw when they agreed
     * @param  array<string, string|null>  $details  billing details; also the owner of the domains
     * @param  list<string>  $nameservers  for the domains, cleaned and valid
     * @param  array<string, string>  $authCodes  for the transfers, by ID of the line
     * @param  User|null  $customer  who gets the hosting, when a reseller orders and pays
     * @param  Gift|null  $gift  who gets the hosting, when a customer buys it for somebody else
     */
    public function place(User $user, array $lines, Currency $currency, ?string $couponCode, int $expectedTotal, array $details, array $nameservers = [], array $authCodes = [], ?User $customer = null, ?Gift $gift = null): Invoice
    {
        $this->mustBeFree($lines);

        $invoice = DB::transaction(function () use ($user, $lines, $currency, $couponCode, $expectedTotal, $details, $nameservers, $authCodes, $customer, $gift): Invoice {
            // One order at a time for each customer, and for each coupon.
            User::query()->lockForUpdate()->findOrFail($user->id);
            if ($gift?->email === Str::lower($user->email)) {
                throw new BillingException(__('This is your own email address. Order it for yourself, or give the address of the other person.'));
            }
            $owner = $gift === null ? $customer ?? $user : $gift->account();
            $this->types->mustBeFree(array_values(array_filter(array_column($lines, 'plan'))), $owner, $gift?->email, $gift->name ?? $customer?->name);
            foreach ($lines as $line) {
                if ($line->domain !== null) {
                    $this->mustNotBeOrdered($user, $line->domain->toString());
                }
            }
            $coupon = $couponCode === null ? null : $this->coupon($couponCode, $user, $currency);
            $quote = self::quote($lines, $currency, $details['country'] ?? null, $coupon);
            if ($quote->total !== $expectedTotal) {
                throw new BillingException(__('The price has changed. Check the new total and order again.'));
            }
            $user->profile()->updateOrCreate([], $details);
            $order = $user->orders()->create([
                'customer_id' => $customer?->id,
                'gift_name' => $gift?->name,
                'gift_email' => $gift?->email,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'status' => OrderStatus::Pending,
                'currency' => $currency,
                'total' => $quote->total,
            ]);

            $text = [];
            foreach ($lines as $line) {
                array_push($text, ...match (true) {
                    $line->plan !== null && $line->price !== null => $this->addHosting($order, $user, $gift === null ? $customer : $owner, $gift->name ?? $customer?->name, $line->plan, $line->price, $line),
                    $line->domain !== null => $this->addDomain($order, $line->domain, $line, $nameservers, $authCodes[$line->id] ?? null, ['name' => $user->name, 'email' => $user->email, ...$details]),
                    default => [],
                });
            }

            return $this->invoices->make($user, $order, $quote, $text, $details);
        });
        $user->notify(new InvoiceCreated($invoice));

        return $invoice;
    }

    /** @return list<array{description: string, amount: int}> */
    private function addHosting(Order $order, User $user, ?User $customer, ?string $forName, Plan $plan, PlanPrice $price, CartLine $line): array
    {
        $order->items()->create([
            'plan_id' => $plan->id,
            'server_id' => $this->servers->pick($plan, $user, $customer)->id,
            'plan_name' => $plan->name,
            'package_slug' => $plan->package_slug,
            'cycle' => $price->cycle,
            'amount' => $price->amount,
            'resale_amount' => $line->resaleAmount,
            'setup_fee' => $price->setup_fee,
            'options' => $line->options === [] ? null : $line->options,
        ]);
        $months = $price->cycle->months();
        $lines = [['description' => "{$plan->name}, {$months} ".($months === 1 ? 'month' : 'months').($forName === null ? '' : ", for {$forName}"), 'amount' => $price->amount]];
        if ($price->setup_fee > 0) {
            $lines[] = ['description' => "Setup of {$plan->name}", 'amount' => $price->setup_fee];
        }

        return $lines;
    }

    /**
     * @param  list<string>  $nameservers
     * @param  array<string, string|null>  $owner
     * @return list<array{description: string, amount: int}>
     */
    private function addDomain(Order $order, DomainName $name, CartLine $line, array $nameservers, ?string $authCode, array $owner): array
    {
        $domain = $name->toString();
        $order->domainOrders()->create([
            'tld_id' => $name->tld?->id,
            'action' => $line->action,
            'name' => $domain,
            'registrar' => $name->tld?->registrar,
            'years' => $line->years,
            'amount' => $line->amount,
            'nameservers' => $nameservers,
            'contact' => $owner,
            'auth_code' => $line->isTransfer() ? $authCode : null,
        ]);

        return [['description' => "{$line->action->label()} of {$domain}, {$line->years} ".($line->years === 1 ? 'year' : 'years'), 'amount' => $line->amount]];
    }

    /**
     * Asks the registrars now, before anything is locked.
     *
     * @param  list<CartLine>  $lines
     */
    private function mustBeFree(array $lines): void
    {
        foreach ($lines as $line) {
            $name = $line->domain;
            if ($name?->tld === null || $line->action !== DomainAction::Register) {
                continue;
            }
            $found = $this->search->check($name->label, collect([$name->tld]), fresh: true)[$name->tld->name];
            if (! $found->canBeOrdered()) {
                throw new BillingException(count($lines) === 1
                    ? __('This domain cannot be registered now. Search again.')
                    : __(':name cannot be registered now. Take it out of your cart, or search again.', ['name' => $name->toString()]));
            }
        }
    }

    private function mustNotBeOrdered(User $user, string $domain): void
    {
        if (Domain::query()->where('claim', $domain)->exists()) {
            throw new BillingException(__(':name is already with us.', ['name' => $domain]));
        }
        $isOrdered = DomainOrder::query()->where('name', $domain)->tap(DomainOrder::open(...))
            ->whereHas('order', fn ($query) => $query->where('user_id', $user->id))
            ->where(fn ($query) => $query->whereNull('domain_id')->orWhereHas('domain', fn ($query) => $query->where('status', '!=', DomainStatus::Closed)))
            ->exists();
        if ($isOrdered) {
            throw new BillingException(__('You have already ordered :name. Look at your orders.', ['name' => $domain]));
        }
    }

    private function coupon(string $code, User $user, Currency $currency): Coupon
    {
        $coupon = Coupon::withCode($code)->lockForUpdate()->first();
        $problem = $coupon === null ? 'This coupon is not valid.' : $coupon->problemFor($user, $currency);

        return $coupon !== null && $problem === null ? $coupon : throw new BillingException(__((string) $problem));
    }
}
