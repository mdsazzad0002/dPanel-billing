<?php

namespace Tests\Feature\Billing;

use App\Enums\DomainAction;
use App\Enums\OrderStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class OrderTest extends BillingTestCase
{
    /** @param array<string, mixed> $item */
    private function placed(OrderStatus $status, array $item = [], ?User $user = null): Order
    {
        $order = ($user ?? $this->client)->orders()->create(['status' => $status, 'currency' => 'BDT', 'total' => 100000]);
        $order->items()->create($item + ['plan_id' => $this->plan->id, 'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'amount' => 100000]);

        return $order;
    }

    /**
     * @param  array<string, string>  $query
     * @return list<int>
     */
    private function ids(string $route, array $query = []): array
    {
        $ids = [];
        $this->get(route($route, $query))->assertOk()->assertInertia(function (Assert $page) use (&$ids): void {
            $ids = array_column($page->toArray()['props']['orders']['data'], 'id');
        });

        return $ids;
    }

    public function test_an_order_from_the_checkout_to_the_end(): void
    {
        $invoice = $this->invoice();
        $order = Order::query()->sole();

        $this->get(route('invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page->where('order_id', $order->id));
        $this->get(route('orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('client/orders/Show')
            ->where('order.stage', 'unpaid')->where('order.total', 100000)
            ->where('items.0.title', 'Basic')->where('items.0.what', 'New hosting')->where('items.0.is_done', false)->where('items.0.target_id', null)
            ->where('invoice.id', $invoice->id)->where('invoice.balance', 100000)
            ->where('in_review', false));

        $this->actingAs($this->admin)->post(route('admin.invoices.payments.store', $invoice), ['amount' => '1000', 'transaction_id' => 'T1'])->assertSessionHasNoErrors();
        $this->actingAs($this->client)->get(route('orders.show', $order))->assertInertia(fn (Assert $page) => $page
            ->where('order.stage', 'working')->where('invoice.balance', 0)->whereNot('items.0.target_id', null));

        $order->items()->update(['fulfilled_at' => now()]);
        $this->get(route('orders.show', $order))->assertInertia(fn (Assert $page) => $page->where('order.stage', 'done')->where('items.0.is_done', true));
    }

    public function test_the_stages_in_the_lists(): void
    {
        $unpaid = $this->placed(OrderStatus::Pending);
        $working = $this->placed(OrderStatus::Paid);
        $problem = $this->placed(OrderStatus::Paid, ['error' => 'Server is full of secrets']);
        $done = $this->placed(OrderStatus::Paid, ['fulfilled_at' => now()]);
        $cancelled = $this->placed(OrderStatus::Cancelled);
        // One of two is ready: the order is not.
        $half = $this->placed(OrderStatus::Paid, ['fulfilled_at' => now()]);
        $half->domainOrders()->create(['action' => DomainAction::Register, 'name' => 'shop.com', 'registrar' => 'manual', 'years' => 2, 'amount' => 5000]);

        $this->actingAs($this->client);
        $this->assertSame([$half->id, $cancelled->id, $done->id, $problem->id, $working->id, $unpaid->id], $this->ids('orders.index'));
        $this->assertSame([$half->id, $problem->id, $working->id], $this->ids('orders.index', ['filter' => 'working']));
        $this->assertSame([$done->id], $this->ids('orders.index', ['filter' => 'done']));
        $this->get(route('orders.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['' => 6, 'unpaid' => 1, 'working' => 3, 'done' => 1, 'cancelled' => 1])
            ->where('orders.data.0.titles', ['Basic', 'shop.com']));
        $this->get(route('orders.show', $half))->assertInertia(fn (Assert $page) => $page->where('items.1.what', 'Domain, registration, 2 years'));
        // What went wrong is for the staff.
        $this->get(route('orders.show', $problem))->assertDontSee('secrets')->assertInertia(fn (Assert $page) => $page->where('order.stage', 'working'));

        $this->actingAs($this->admin);
        $this->assertSame([$problem->id], $this->ids('admin.orders.index', ['filter' => 'problem']));
        $this->assertSame([$half->id, $working->id], $this->ids('admin.orders.index', ['filter' => 'working']));
        $this->get(route('admin.orders.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['' => 6, 'problem' => 1, 'working' => 2, 'unpaid' => 1, 'done' => 1, 'cancelled' => 1])
            ->where('orders.data.3.stage', 'problem')->where('orders.data.3.customer.email', $this->client->email));
        $this->get(route('admin.orders.show', $problem))->assertInertia(fn (Assert $page) => $page
            ->component('admin/orders/Show')->where('items.0.error', 'Server is full of secrets')->where('customer.id', $this->client->id));
    }

    public function test_search(): void
    {
        $other = User::factory()->create(['name' => 'Another Person', 'email' => 'another@example.test']);
        $shop = $this->placed(OrderStatus::Pending, ['plan_name' => 'Shop']);
        $basic = $this->placed(OrderStatus::Pending);
        $theirs = $this->placed(OrderStatus::Pending, ['plan_name' => 'Shop'], $other);

        $this->actingAs($this->client);
        $this->assertSame([$shop->id], $this->ids('orders.index', ['search' => 'shop']));
        $this->assertSame([$basic->id], $this->ids('orders.index', ['search' => "#{$basic->id}"]));
        $this->assertSame([], $this->ids('orders.index', ['search' => "#{$theirs->id}"]));
        $this->assertSame([], $this->ids('orders.index', ['search' => 'shop', 'filter' => 'done']));

        $this->actingAs($this->admin);
        $this->assertSame([$theirs->id, $shop->id], $this->ids('admin.orders.index', ['search' => 'shop']));
        $this->assertSame([$theirs->id], $this->ids('admin.orders.index', ['search' => 'another@']));
    }

    public function test_search_by_the_number_of_the_invoice(): void
    {
        $invoice = $this->invoice();
        $this->assertSame([$invoice->order_id], $this->ids('orders.index', ['search' => Invoice::query()->sole()->number]));
    }

    public function test_orders_of_others_are_not_shown(): void
    {
        $order = $this->placed(OrderStatus::Pending);

        $this->get(route('orders.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertNotFound();
        $this->get(route('admin.orders.index'))->assertForbidden();
        $this->get(route('admin.orders.show', $order))->assertForbidden();
    }
}
