<?php

namespace App\Http\Controllers\Reseller;

use App\Concerns\PresentsServices;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Billing\CreditLedger;
use App\Support\Currencies;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    use PresentsServices;

    public function index(Request $request, CreditLedger $credits): Response
    {
        $reseller = $request->user();
        $active = $reseller->soldServices()->where('status', ServiceStatus::Active);

        // Per month: a year counts for a twelfth. Only hosting with a selling price tells a profit.
        $months = [];
        foreach ((clone $active)->get(['currency', 'cycle', 'amount', 'resale_amount']) as $service) {
            $row = $months[$service->currency->value] ?? ['cost' => 0.0, 'sales' => 0.0, 'unpriced' => 0];
            $row['cost'] += $service->amount / $service->cycle->months();
            $row['sales'] += ($service->resale_amount ?? 0) / $service->cycle->months();
            $row['unpriced'] += $service->resale_amount === null ? 1 : 0;
            $months[$service->currency->value] = $row;
        }

        return Inertia::render('reseller/Overview', [
            'discount' => $reseller->reseller_discount,
            'counts' => [
                'customers' => $reseller->customers()->count(),
                'active' => $active->count(),
                'suspended' => $reseller->soldServices()->where('status', ServiceStatus::Suspended)->count(),
                'unpaid' => $reseller->invoices()->where('status', InvoiceStatus::Unpaid)->count(),
            ],
            'credit' => (object) $credits->balances($reseller),
            'months' => array_map(
                fn (string $currency, array $row) => ['currency' => $currency, 'cost' => (int) round($row['cost']), 'sales' => (int) round($row['sales']), 'unpriced' => $row['unpriced']],
                array_keys($months), $months,
            ),
            'latest' => $reseller->soldServices()->with('user')->latest('id')->limit(5)->get()
                ->map($this->soldServiceRow(...)),
        ]);
    }

    public function prices(Request $request): Response
    {
        $reseller = $request->user();
        $currency = Currencies::choose($request);

        return Inertia::render('reseller/Prices', [
            'discount' => $reseller->reseller_discount,
            'currency' => $currency->value,
            'currencies' => array_column(Currencies::all(), 'value'),
            'plans' => Plan::forResellers()->map(fn (Plan $plan) => [
                ...$plan->only(['id', 'name', 'description']),
                'limits' => $plan->limits(),
                'prices' => $plan->pricesIn($currency)->map(fn (PlanPrice $price) => [
                    'cycle' => $price->cycle, 'retail' => $price->amount, 'amount' => $price->forReseller($reseller)->amount,
                    'setup_fee' => $price->forReseller($reseller)->setup_fee,
                ]),
            ])->values(),
        ]);
    }
}
