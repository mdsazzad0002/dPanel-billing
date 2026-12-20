<?php

namespace App\Http\Controllers\Reseller;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\ClientProfile;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Billing\BillingException;
use App\Services\Billing\CartLine;
use App\Services\Billing\CartOrderer;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\PaymentRecorder;
use App\Services\Billing\Quote;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Hosting for a customer. The reseller pays, with credit when there is enough. */
class OrderController extends Controller
{
    public function create(Request $request, int $customer, CreditLedger $credits): Response
    {
        $reseller = $request->user();
        $customer = $reseller->customers()->findOrFail($customer);
        $currency = Currencies::choose($request);

        return Inertia::render('reseller/customers/Order', [
            'customer' => $customer->only(['id', 'name', 'email']),
            'currency' => $currency->value,
            'currencies' => array_column(Currencies::all(), 'value'),
            'credit' => $credits->balance($reseller, $currency),
            'plans' => Plan::forResellers()->map(fn (Plan $plan) => [
                ...$plan->only(['id', 'name', 'description']),
                'prices' => $plan->pricesIn($currency)->map(function (PlanPrice $price) use ($reseller): array {
                    $own = $price->forReseller($reseller);
                    $quote = Quote::for($own, $reseller->profile?->country);

                    return [
                        'cycle' => $price->cycle, 'retail' => $price->amount, 'amount' => $own->amount, 'setup_fee' => $own->setup_fee,
                        'tax_name' => $quote->taxName, 'tax' => $quote->tax, 'total' => $quote->total,
                    ];
                }),
            ])->values(),
            // An invoice needs them, and the tax depends on the country.
            'needs_details' => $reseller->profile === null,
        ]);
    }

    public function store(Request $request, int $customer, CartOrderer $orders, CreditLedger $credits, PaymentRecorder $payments): RedirectResponse
    {
        $reseller = $request->user();
        $customer = $reseller->customers()->findOrFail($customer);
        $currency = Currency::from($request->validate(['currency' => ['required', Rule::in(array_column(Currencies::all(), 'value'))]])['currency']);
        $data = $request->validate([
            'plan' => ['required', 'integer'],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
            'total' => ['required', 'integer', 'min:0'],
            'resale' => ['nullable', 'string', 'regex:'.$currency->pattern()],
        ], attributes: ['resale' => __('selling price')]);
        if ($reseller->profile === null) {
            throw ValidationException::withMessages(['order' => __('Fill in your billing details first.')]);
        }

        try {
            $plan = Plan::forResellers()->find((int) $data['plan']);
            $price = $plan?->priceIn($currency, BillingCycle::from($data['cycle']))?->forReseller($reseller);
            if ($plan === null || $price === null) {
                throw new BillingException(__('This plan is no longer sold that way. Choose again.'));
            }
            $line = CartLine::hosting($plan, $price, resaleAmount: isset($data['resale']) ? Money::toMinor($data['resale']) : null);
            $invoice = $orders->place($reseller, [$line], $currency, null, (int) $data['total'], $reseller->profile->only(ClientProfile::FIELDS), customer: $customer);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        if ($invoice->balance() > 0 && $credits->balance($reseller, $currency) >= $invoice->balance()) {
            // Somebody else can have used the credit meanwhile: then the invoice waits.
            rescue(fn () => $payments->payWithCredit($invoice), report: fn (\Throwable $e) => ! $e instanceof BillingException);
        }
        if ($invoice->refresh()->balance() > 0) {
            return to_route('invoices.show', $invoice);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ordered and paid. The hosting is being set up.')]);

        return to_route('orders.show', $invoice->order_id);
    }
}
