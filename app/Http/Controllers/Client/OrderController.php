<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsOrders;
use App\Concerns\ReadsListQuery;
use App\Enums\OrderStage;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A customer's own orders; someone else's is a 404. */
class OrderController extends Controller
{
    use PresentsInvoices, PresentsOrders, ReadsListQuery;

    private const FILTERS = ['unpaid', 'working', 'done', 'cancelled'];

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, self::FILTERS, ['created_at', 'total']);
        $filtered = fn (string $filter) => $request->user()->orders()->getQuery()
            // To the customer a problem is still being worked on.
            ->when(OrderStage::tryFrom($filter), fn (Builder $query, OrderStage $stage) => $query->where(
                fn (Builder $query) => Order::atStage($query, ...($stage === OrderStage::Working ? [$stage, OrderStage::Problem] : [$stage])),
            ));

        return Inertia::render('client/orders/Index', [
            'orders' => $filtered($list['filter'])->with(['items', 'domainOrders', 'invoice'])
                ->when($list['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => Order::matching($query, $list['search'], $this->like($list['search']))))
                ->tap(fn (Builder $query) => $this->sortList($query, $list))
                ->paginate(20)->withQueryString()->through(fn (Order $order) => $this->orderRow($order)),
            'list' => $list,
            'counts' => collect(['', ...self::FILTERS])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }

    public function show(Request $request, int $order): Response
    {
        $order = $request->user()->orders()->with(['items', 'domainOrders', 'invoice'])->findOrFail($order);
        $invoice = $order->invoice;

        return Inertia::render('client/orders/Show', [
            'order' => [...$this->orderRow($order), 'coupon' => $order->coupon_code],
            'items' => $this->orderItems($order),
            'invoice' => $invoice === null ? null : [...$this->invoiceRow($invoice), 'balance' => $invoice->balance()],
            'in_review' => (bool) $invoice?->payments()->where('status', PaymentStatus::Review)->exists(),
        ]);
    }
}
