<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Models\Plan;
use App\Models\Tld;
use App\Services\Domains\DomainName;
use App\Services\Domains\RegistrarManager;
use App\Support\Selling;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a visitor has chosen, also before they log in. It is kept in the
 * session: only the choices, never a price.
 *
 * @phpstan-type Item array{plan?: int, cycle?: string, os?: string, hostname?: string, domain?: string, action?: string, years?: int, title: string}
 */
class Cart
{
    /** Every domain in it is checked while the customer waits. */
    public const MOST = 10;

    private const KEY = 'cart';

    public function __construct(private readonly Session $session, private readonly RegistrarManager $registrars) {}

    public function count(): int
    {
        return count($this->items());
    }

    public function addPlan(Plan $plan, ?BillingCycle $cycle): void
    {
        $same = Selling::onePerType() ? Plan::query()->whereKey(array_column($this->items(), 'plan'))->where('category', $plan->category)->value('name') : null;
        if ($same !== null) {
            throw new BillingException(__('One person can have one package of :type, and :plan is in your cart already. Take it out to choose another.', ['type' => $plan->category->label(), 'plan' => $same]));
        }
        $this->add('h'.Str::lower(Str::random(7)), ['plan' => $plan->id, 'title' => $plan->name, ...($cycle === null ? [] : ['cycle' => $cycle->value])]);
    }

    /** The same name again replaces the first. */
    public function addDomain(DomainName $name, DomainAction $action): void
    {
        $domain = $name->toString();
        $this->add('d'.substr(md5($domain), 0, 7), ['domain' => $domain, 'action' => $action->value, 'title' => $domain]);
    }

    /** @param array{cycle?: string, os?: string, hostname?: string|null, years?: int} $changes */
    public function change(string $id, array $changes): void
    {
        $items = $this->items();
        if (isset($items[$id])) {
            $this->session->put(self::KEY, [...$items, $id => array_filter([...$items[$id], ...$changes], fn (mixed $value) => $value !== null)]);
        }
    }

    public function remove(string $id): void
    {
        $this->session->put(self::KEY, Arr::except($this->items(), [$id]));
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    /**
     * With the prices of now. What is not sold any more is left out.
     *
     * @return list<CartLine>
     */
    public function lines(Currency $currency): array
    {
        $items = $this->items();
        $plans = Plan::query()->whereKey(array_column($items, 'plan'))->with(['prices', 'servers.packages'])->get()->keyBy('id');
        $tlds = array_column($items, 'domain') === [] ? collect() : $this->registrars->tldsForSale();

        $lines = [];
        foreach ($items as $id => $item) {
            $lines[] = isset($item['plan']) ? $this->hosting((string) $id, $item, $plans->get($item['plan']), $currency) : $this->domain((string) $id, $item, $tlds, $currency);
        }

        return array_values(array_filter($lines));
    }

    /**
     * Takes out what is not sold any more.
     *
     * @param  list<CartLine>  $lines
     * @return list<string> what it was
     */
    public function dropAllBut(array $lines): array
    {
        $gone = Arr::except($this->items(), array_column($lines, 'id'));
        foreach (array_keys($gone) as $id) {
            $this->remove((string) $id);
        }

        return array_column($gone, 'title');
    }

    /** @param Item $item */
    private function add(string $id, array $item): void
    {
        $items = [...$this->items(), $id => $item];
        if (count($items) > self::MOST) {
            throw new BillingException(__('Your cart is full. Order what is in it first.'));
        }
        $this->session->put(self::KEY, $items);
    }

    /** @param Item $item */
    private function hosting(string $id, array $item, ?Plan $plan, Currency $currency): ?CartLine
    {
        if ($plan === null || ! $plan->isForSale()) {
            return null;
        }
        $price = $plan->priceIn($currency, BillingCycle::tryFrom($item['cycle'] ?? '')) ?? $plan->pricesIn($currency)->first();
        $options = [];
        if ($plan->isVps()) {
            $systems = array_map(strval(...), array_keys($plan->operatingSystems()));
            $os = $item['os'] ?? '';
            $options['os'] = in_array($os, $systems, true) ? $os : $systems[0];
            if (($item['hostname'] ?? '') !== '') {
                $options['hostname'] = $item['hostname'];
            }
        }

        return $price === null ? null : CartLine::hosting($plan, $price, $options, $id);
    }

    /**
     * @param  Item  $item
     * @param  Collection<int, Tld>  $tlds
     */
    private function domain(string $id, array $item, Collection $tlds, Currency $currency): ?CartLine
    {
        $name = DomainName::full($item['domain'] ?? '', $tlds);
        $action = DomainAction::tryFrom($item['action'] ?? '') ?? DomainAction::Register;
        $price = $name?->tld?->priceIn($currency)?->for($action);
        if ($name?->tld === null || $price === null) {
            return null;
        }
        $years = $action === DomainAction::Transfer ? 1 : max(1, min($name->tld->max_years, $item['years'] ?? 1));

        return CartLine::domain($name, $action, $years, $price * $years, $id);
    }

    /** @return array<string, Item> by ID */
    private function items(): array
    {
        $items = $this->session->get(self::KEY);

        return is_array($items) ? $items : [];
    }
}
