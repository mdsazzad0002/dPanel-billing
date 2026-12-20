<?php

namespace App\Http\Controllers\Admin;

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

class OrderController extends Controller
{
    use PresentsInvoices, PresentsOrders, ReadsListQuery;

    private const FILTERS = ['problem', 'working', 'unpaid', 'done', 'cancelled'];

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, self::FILTERS, ['created_at', 'total']);
        $filtered = fn (string $filter) => Order::query()
            ->when(OrderStage::tryFrom($filter), fn (Builder $query, OrderStage $stage) => $query->where(fn (Builder $query) => Order::atStage($query, $stage)));

        return Inertia::render('admin/orders/Index', [
            'orders' => $filtered($list['filter'])->with(['items', 'domainOrders', 'invoice', 'user'])
                ->when($list['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => Order::matching($query, $list['search'], $this->like($list['search']))
                    ->orWhereHas('user', fn (Builder $query) => $query->whereAny(['name', 'email'], 'like', $this->like($list['search'])))))
                ->tap(fn (Builder $query) => $this->sortList($query, $list))
                ->paginate(30)->withQueryString()->through(fn (Order $order) => [
                    ...$this->orderRow($order, forStaff: true),
                    'customer' => $order->user->only(['id', 'name', 'email']),
                ]),
            'list' => $list,
            'counts' => collect(['', ...self::FILTERS])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }

    public function show(Order $order): Response
    {
        $order->load(['items', 'domainOrders', 'invoice', 'user']);
        $invoice = $order->invoice;

        return Inertia::render('admin/orders/Show', [
            'order' => [...$this->orderRow($order, forStaff: true), 'coupon' => $order->coupon_code],
            'items' => $this->orderItems($order, forStaff: true),
            'invoice' => $invoice === null ? null : [...$this->invoiceRow($invoice), 'balance' => $invoice->balance()],
            'in_review' => (bool) $invoice?->payments()->where('status', PaymentStatus::Review)->exists(),
            'customer' => $order->user->only(['id', 'name', 'email']),
        ]);
    }
}
