<?php

namespace App\Http\Controllers\Store;

use App\Concerns\ChoosesCountry;
use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\CartOrderRequest;
use App\Models\ClientProfile;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Billing\BillingException;
use App\Services\Billing\Cart;
use App\Services\Billing\CartLine;
use App\Services\Billing\CartOrderer;
use App\Services\Billing\HostingTypes;
use App\Services\Billing\Quote;
use App\Services\Domains\DomainName;
use App\Services\Domains\Nameservers;
use App\Services\Domains\RegistrarManager;
use App\Support\Countries;
use App\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Anyone can fill a cart; to order what is in it they log in. */
class CartController extends Controller
{
    use ChoosesCountry;

    public function __construct(private readonly Cart $cart) {}

    public function index(Request $request): Response
    {
        $currency = Currencies::choose($request);
        $lines = $this->cart->lines($currency);

        return Inertia::render('store/Cart', [
            'gone' => $this->cart->dropAllBut($lines),
            'lines' => array_map(fn (CartLine $line) => $this->line($line, $currency), $lines),
            'currency' => $currency->value,
            'currencies' => Currencies::activeCodes(),
            'quote' => $this->quote(CartOrderer::quote($lines, $currency, $this->country($request))),
        ]);
    }

    public function plan(Request $request, Plan $plan): RedirectResponse
    {
        $plan->load(['prices', 'servers.packages']);
        abort_unless($plan->isForSale(), 404);
        $data = $request->validate(['cycle' => ['nullable', Rule::enum(BillingCycle::class)]]);

        return $this->add(fn () => $this->cart->addPlan($plan, BillingCycle::tryFrom($data['cycle'] ?? '')), $plan->name);
    }

    public function domain(Request $request, RegistrarManager $registrars): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:253'],
            'action' => ['required', Rule::enum(DomainAction::class)->except(DomainAction::Renew)],
        ]);
        $action = DomainAction::from($data['action']);
        $name = DomainName::full($data['name'], $registrars->tldsForSale());
        abort_if($name?->tld?->priceIn(Currencies::main())?->for($action) === null, 404);

        return $this->add(fn () => $this->cart->addDomain($name, $action), $name->toString());
    }

    public function update(Request $request, string $item): RedirectResponse
    {
        $this->cart->change($item, $request->validate([
            'cycle' => ['sometimes', 'required', Rule::enum(BillingCycle::class)],
            'os' => ['sometimes', 'required', 'string', 'max:100'],
            'hostname' => ['sometimes', 'nullable', 'string', 'max:63', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?$/D'],
            'years' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:10'],
        ], ['hostname.regex' => __('Use only letters, digits and dashes, such as my-server.')]));

        return back();
    }

    public function destroy(string $item): RedirectResponse
    {
        $this->cart->remove($item);

        return back();
    }

    public function checkout(Request $request, HostingTypes $types): Response|RedirectResponse
    {
        $currency = Currencies::choose($request);
        $lines = $this->cart->lines($currency);
        // The cart says what is gone.
        if ($lines === [] || count($lines) !== $this->cart->count()) {
            return to_route('cart.index');
        }
        $code = $request->string('coupon')->trim()->toString();
        $coupon = $code === '' ? null : Coupon::withCode($code)->first();
        $hasHosting = array_any($lines, fn (CartLine $line) => $line->plan !== null);
        $problem = match (true) {
            $code === '' => null,
            $coupon === null => 'This coupon is not valid.',
            ! $hasHosting => 'This coupon is for hosting only.',
            default => $coupon->problemFor($request->user(), $currency),
        };
        $coupon = $problem === null ? $coupon : null;
        $nameservers = Nameservers::default();

        return Inertia::render('store/CartCheckout', [
            'lines' => array_map(fn (CartLine $line) => $this->line($line, $currency), $lines),
            'currency' => $currency->value,
            'coupon' => $coupon?->code,
            'coupon_error' => $problem === null ? null : __($problem),
            'has_hosting' => $hasHosting,
            'held_type' => $types->heldIn(array_values(array_filter(array_column($lines, 'plan'))), $request->user()),
            'quote' => $this->quote(CartOrderer::quote($lines, $currency, $this->country($request), $coupon)),
            'nameservers' => Nameservers::areValid($nameservers) ? $nameservers : [],
            'profile' => $request->user()->profile?->only(ClientProfile::FIELDS),
            'countries' => Countries::codes(),
        ]);
    }

    public function place(CartOrderRequest $request, CartOrderer $orders): RedirectResponse
    {
        $lines = $request->lines();
        if ($lines === [] || count($lines) !== $this->cart->count()) {
            return to_route('cart.index');
        }

        try {
            $invoice = $orders->place(
                $request->user(),
                $lines,
                Currency::from($request->validated('currency')),
                $request->string('coupon')->trim()->toString() ?: null,
                $request->integer('total'),
                $request->details(),
                $request->validated('nameservers', []),
                $request->authCodes(),
                gift: $request->gift(),
            );
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }
        $this->cart->clear();

        return to_route('invoices.show', $invoice);
    }

    private function add(callable $add, string $what): RedirectResponse
    {
        try {
            $add();
            Inertia::flash('toast', ['type' => 'success', 'message' => __(':what is in your cart.', ['what' => $what])]);
        } catch (BillingException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return back();
    }

    /** @return array<string, mixed> `CartLine` in resources/js/types/order.ts */
    private function line(CartLine $line, Currency $currency): array
    {
        $common = ['id' => $line->id, 'title' => $line->title(), 'amount' => $line->amount];
        if ($line->plan !== null && $line->price !== null) {
            return [
                ...$common,
                'type' => 'hosting',
                'cycle' => $line->price->cycle->value,
                'setup_fee' => $line->price->setup_fee,
                'prices' => $line->plan->pricesIn($currency)->map(fn (PlanPrice $price) => $price->only(['cycle', 'amount', 'setup_fee'])),
                // Only for a VPS.
                'operating_systems' => $line->plan->isVps() ? collect($line->plan->operatingSystems())->map(fn (string $name, string $key) => ['key' => $key, 'name' => $name])->values() : null,
                'os' => $line->options['os'] ?? null,
                'hostname' => $line->options['hostname'] ?? null,
            ];
        }

        return [
            ...$common,
            'type' => 'domain',
            'action' => $line->action->value,
            'years' => $line->years,
            'max_years' => $line->isTransfer() ? 1 : $line->domain?->tld?->max_years,
            'renew_price' => $line->domain?->tld?->priceIn($currency)?->renew,
        ];
    }

    /** @return array<string, mixed> */
    private function quote(Quote $quote): array
    {
        return [
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'tax_name' => $quote->taxName,
            'tax_rate' => $quote->taxRate,
            'tax' => $quote->tax,
            'total' => $quote->total,
        ];
    }
}
