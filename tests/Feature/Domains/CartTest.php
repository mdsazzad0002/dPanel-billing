<?php

namespace Tests\Feature\Domains;

use App\Enums\DomainAction;
use App\Enums\InvoiceStatus;
use App\Jobs\FulfilDomainOrder;
use App\Jobs\FulfilOrderItem;
use App\Models\Coupon;
use App\Models\DomainOrder;
use App\Models\GatewaySetting;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class CartTest extends DomainTestCase
{
    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([FulfilOrderItem::class, FulfilDomainOrder::class]);
        $this->plan = Plan::factory()->create(['name' => 'Basic']);
        $this->plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 100000]);
        $this->plan->prices()->create(['currency' => 'BDT', 'cycle' => 'annually', 'amount' => 900000, 'setup_fee' => 50000]);
        $server = Server::factory()->create();
        $server->packages()->create(['slug' => 'starter', 'name' => 'Starter', 'storage_mb' => 5120, 'websites' => 1, 'databases' => 1, 'mailboxes' => 1, 'bandwidth_gb' => 0]);
        $this->plan->servers()->attach($server);
    }

    private function addDomain(string $name, string $action = 'register'): TestResponse
    {
        return $this->post(route('cart.domain'), ['name' => $name, 'action' => $action]);
    }

    /** @return list<array<string, mixed>> */
    private function lines(): array
    {
        $lines = [];
        $this->get(route('cart.index'))->assertOk()->assertInertia(function (Assert $page) use (&$lines): void {
            $lines = $page->toArray()['props']['lines'];
        });

        return $lines;
    }

    /** @param array<string, mixed> $changes */
    private function place(int $total, array $changes = []): TestResponse
    {
        return $this->post(route('cart.place'), $changes + [
            'currency' => 'BDT', 'total' => $total, 'phone' => '+880 1700-000000', 'address' => '1 Test Road', 'city' => 'Dhaka', 'postcode' => '1205', 'country' => 'BD',
        ]);
    }

    public function test_a_visitor_fills_a_cart_and_orders_after_logging_in(): void
    {
        Setting::write(['one_per_type' => '0']);
        $this->post(route('cart.plan', $this->plan), ['cycle' => 'annually'])->assertRedirect();
        $this->post(route('cart.plan', $this->plan))->assertRedirect();
        $this->addDomain('example.com');
        $this->addDomain('example.com');
        $this->addDomain('move.com', 'transfer');
        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('cart_count', 4));

        $lines = $this->lines();
        $this->assertSame(['Basic', 'Basic', 'example.com', 'move.com'], array_column($lines, 'title'));
        $this->assertSame([950000, 100000, 150000, 160000], array_column($lines, 'amount'));
        $this->put(route('cart.update', $lines[2]['id']), ['years' => 2])->assertSessionHasNoErrors();
        $this->put(route('cart.update', $lines[0]['id']), ['cycle' => 'monthly'])->assertSessionHasNoErrors();
        $this->assertSame([100000, 100000, 300000, 160000], array_column($this->lines(), 'amount'));

        $this->get(route('cart.checkout'))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $this->client->email, 'password' => 'password'])->assertRedirect(route('cart.checkout'));
        $this->get(route('cart.checkout'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('store/CartCheckout')->has('lines', 4)->where('quote.total', 660000));

        $this->place(660000)->assertSessionHasErrors("auth_codes.{$lines[3]['id']}");
        $this->place(1, ['auth_codes' => [$lines[3]['id'] => 'S3cret']])->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
        $this->place(660000, ['auth_codes' => [$lines[3]['id'] => 'S3cret']])->assertSessionHasNoErrors();

        $invoice = Invoice::query()->sole();
        $order = Order::query()->sole();
        $this->assertSame([660000, 4], [$invoice->total, $invoice->items()->count()]);
        $this->assertSame(2, $order->items()->count());
        $domains = $order->domainOrders()->orderBy('id')->get();
        $this->assertSame([DomainAction::Register, 2, null], [$domains[0]->action, $domains[0]->years, $domains[0]->auth_code]);
        $this->assertSame([DomainAction::Transfer, 1, 'S3cret'], [$domains[1]->action, $domains[1]->years, $domains[1]->auth_code]);
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $domains[0]->nameservers);

        // The cart is empty, so a second click orders nothing.
        $this->place(660000)->assertRedirect(route('cart.index'));
        $this->assertSame(1, Order::query()->count());
    }

    public function test_one_payment_starts_everything(): void
    {
        Setting::write(['one_per_type' => '0']);
        $this->actingAs($this->client);
        $this->post(route('cart.plan', $this->plan));
        $this->post(route('cart.plan', $this->plan));
        $this->addDomain('example.com');
        $this->place(350000)->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('admin.invoices.payments.store', Invoice::query()->sole()), ['amount' => '3500', 'transaction_id' => 'T1'])->assertSessionHasNoErrors();

        Queue::assertPushedTimes(FulfilOrderItem::class, 2);
        Queue::assertPushedTimes(FulfilDomainOrder::class, 1);
        // Both on the only server, so the second has an email of its own.
        $services = $this->client->services()->orderBy('id')->get();
        $this->assertNull($services[0]->panel_email);
        $this->assertStringContainsString("+h{$services[1]->id}@", (string) $services[1]->panel_email);
    }

    public function test_an_order_with_a_domain_is_never_approved_by_itself(): void
    {
        GatewaySetting::query()->create(['key' => 'manual', 'is_enabled' => true, 'is_sandbox' => false, 'currencies' => ['BDT'], 'config' => ['instructions' => 'Send it', 'auto_approve' => '1']]);
        $this->actingAs(User::factory()->create());
        $this->post(route('cart.plan', $this->plan));
        $this->addDomain('example.com');
        $this->place(250000)->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();

        $this->post(route('invoices.claim', $invoice), ['transaction' => 'TRX1'])->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_when_one_thing_cannot_be_ordered_nothing_is(): void
    {
        $this->actingAs($this->client);
        $this->post(route('cart.plan', $this->plan));
        $this->addDomain('free.com');
        $this->addDomain('taken.com.bd');
        $this->place(350000)->assertSessionHasErrors(['order' => 'taken.com.bd cannot be registered now. Take it out of your cart, or search again.']);

        $this->assertSame([0, 0, 0], [Order::query()->count(), OrderItem::query()->count(), DomainOrder::query()->count()]);
        $this->assertCount(3, $this->lines());
        $this->delete(route('cart.destroy', $this->lines()[2]['id']));
        $this->place(250000)->assertSessionHasNoErrors();
        // Ordered already.
        $this->addDomain('free.com');
        $this->place(150000)->assertSessionHasErrors('order');
    }

    public function test_a_coupon_is_for_the_hosting_in_it(): void
    {
        Coupon::query()->create(['code' => 'HALF', 'percent' => 50, 'is_active' => true, 'once_per_client' => false]);
        $this->actingAs($this->client);
        $this->addDomain('example.com');
        $this->get(route('cart.checkout', ['coupon' => 'half']))->assertInertia(fn (Assert $page) => $page->where('coupon', null)->where('coupon_error', 'This coupon is for hosting only.'));
        $this->post(route('cart.plan', $this->plan));
        $this->get(route('cart.checkout', ['coupon' => 'half']))->assertInertia(fn (Assert $page) => $page->where('coupon', 'HALF')->where('quote.discount', 50000)->where('quote.total', 200000));
        $this->place(200000, ['coupon' => 'HALF'])->assertSessionHasNoErrors();
        $this->assertSame('HALF', Order::query()->sole()->coupon_code);
    }

    public function test_what_is_not_sold_any_more_leaves_the_cart(): void
    {
        $this->actingAs($this->client);
        $this->post(route('cart.plan', $this->plan));
        $this->addDomain('example.com');
        $this->plan->update(['is_public' => false]);

        $this->get(route('cart.checkout'))->assertRedirect(route('cart.index'));
        $this->place(150000)->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertInertia(fn (Assert $page) => $page->where('gone', ['Basic'])->has('lines', 1));
        $this->get(route('cart.checkout'))->assertOk();

        $this->post(route('cart.plan', $this->plan))->assertNotFound();
        $this->addDomain('example.zzz')->assertNotFound();
        $this->addDomain('example.com', 'renew')->assertSessionHasErrors('action');
    }

    public function test_a_cart_has_a_limit(): void
    {
        Setting::write(['one_per_type' => '0']);
        for ($count = 0; $count < 11; $count++) {
            $this->post(route('cart.plan', $this->plan));
        }
        $this->assertCount(10, $this->lines());
        $this->put(route('cart.update', $this->lines()[0]['id']), ['cycle' => 'never', 'years' => 0, 'hostname' => 'a b'])->assertSessionHasErrors(['cycle', 'years', 'hostname']);
    }

    public function test_hosting_only_asks_for_less(): void
    {
        $this->actingAs($this->client);
        $this->post(route('cart.plan', $this->plan));
        $this->place(100000, ['postcode' => '', 'phone' => '01700000000'])->assertSessionHasNoErrors();
        $this->addDomain('example.com');
        $this->place(150000, ['postcode' => '', 'phone' => '01700000000'])->assertSessionHasErrors(['postcode', 'phone']);
        $this->place(150000, ['own_nameservers' => '1', 'nameservers' => ['ns1.example.com', 'ns2.example.com']])->assertSessionHasErrors('nameservers');
    }

    public function test_a_cart_belongs_to_its_visitor(): void
    {
        $this->actingAs($this->client);
        $this->addDomain('example.com');
        $this->post(route('logout'));
        $this->actingAs(User::factory()->create());
        $this->assertSame([], $this->lines());
    }
}
