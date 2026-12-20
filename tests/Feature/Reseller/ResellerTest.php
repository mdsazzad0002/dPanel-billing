<?php

namespace Tests\Feature\Reseller;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilOrderItem;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AccountMade;
use App\Notifications\InvoiceCreated;
use App\Notifications\ServiceChanged;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\PaymentRecorder;
use App\Services\Billing\ServiceRenewer;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class ResellerTest extends BillingTestCase
{
    private User $reseller;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-01 00:00:00');
        $this->reseller = User::factory()->create(['name' => 'Rafi']);
        $this->reseller->forceFill(['reseller_discount' => 25])->save();
        $this->reseller->profile()->create(['company' => 'Rafi Host', 'phone' => '+880 1700-000000', 'address' => '1 Road', 'city' => 'Dhaka', 'country' => 'BD']);
        $this->customer = User::factory()->create(['name' => 'Nila']);
        $this->customer->forceFill(['reseller_id' => $this->reseller->id])->save();

        Http::fake([Server::query()->sole()->url.'/api/whmcs/v1/*' => fn (Request $request) => Http::response(['ok' => true] + (basename($request->url()) === 'sso'
            ? ['url' => 'https://panel.test/whmcs/sso/abc', 'expires_in' => 60]
            : ['account' => ['external_id' => $request['external_id'], 'user_id' => 77, 'delete_after' => now()->addDays(30)->toIso8601String()]]))]);
    }

    /** @param array<string, mixed> $changes */
    private function sell(array $changes = [], ?User $customer = null): TestResponse
    {
        return $this->actingAs($this->reseller)->post(route('reseller.orders.store', $customer ?? $this->customer), $changes + [
            'currency' => 'BDT', 'total' => 75000, 'items' => [$this->item()],
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function item(array $changes = []): array
    {
        return $changes + ['plan' => $this->plan->id, 'cycle' => 'monthly', 'resale' => '900'];
    }

    private function credit(int $amount): void
    {
        app(CreditLedger::class)->change($this->reseller, Currency::BDT, $amount, 'Test');
    }

    private function sold(): Service
    {
        $this->credit(75000);
        $this->sell()->assertSessionHasNoErrors();
        app()->call([new FulfilOrderItem(OrderItem::query()->latest('id')->firstOrFail()), 'handle']);

        return Service::query()->latest('id')->firstOrFail();
    }

    private function biggerPlan(): Plan
    {
        $plan = Plan::factory()->create(['name' => 'Big', 'package_slug' => 'big']);
        $plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 200000]);
        $server = Server::query()->sole();
        $server->packages()->create(['slug' => 'big', 'name' => 'Big', 'storage_mb' => 10240, 'websites' => 5, 'databases' => 5, 'mailboxes' => 5, 'bandwidth_gb' => 0]);
        $plan->servers()->attach($server);

        return $plan;
    }

    public function test_only_a_reseller_opens_the_panel(): void
    {
        foreach (['index', 'prices', 'customers.index', 'services.index'] as $page) {
            $this->actingAs($this->client)->get(route("reseller.{$page}"))->assertForbidden();
            $this->actingAs($this->customer)->get(route("reseller.{$page}"))->assertForbidden();
            $this->actingAs($this->reseller)->get(route("reseller.{$page}"))->assertOk();
        }
        $this->get(route('reseller.prices'))->assertInertia(fn (Assert $page) => $page
            ->where('plans.0.prices.0.retail', 100000)->where('plans.0.prices.0.amount', 75000));
    }

    public function test_an_administrator_makes_a_reseller(): void
    {
        $this->actingAs($this->client)->put(route('admin.customers.reseller', $this->client), ['discount' => 90])->assertForbidden();

        $this->actingAs($this->admin)->put(route('admin.customers.reseller', $this->client), ['discount' => 91])->assertSessionHasErrors('discount');
        $this->put(route('admin.customers.reseller', $this->admin), ['discount' => 10])->assertSessionHasErrors('discount');
        $this->put(route('admin.customers.reseller', $this->customer), ['discount' => 10])->assertSessionHasErrors('discount');
        $this->put(route('admin.customers.reseller', $this->client), ['discount' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10, $this->client->refresh()->reseller_discount);
        $this->get(route('admin.customers.index', ['filter' => 'reseller']))->assertInertia(fn (Assert $page) => $page->has('customers.data', 2)->where('counts.reseller', 2));
        $this->put(route('admin.customers.role', $this->client), ['role' => 'staff'])->assertSessionHasErrors('role');

        $this->put(route('admin.customers.reseller', $this->client), [])->assertSessionHasNoErrors();
        $this->assertFalse($this->client->refresh()->isReseller());
    }

    public function test_a_new_customer_chooses_a_password_with_the_email(): void
    {
        $this->actingAs($this->reseller)->post(route('reseller.customers.store'), ['name' => 'Mina', 'email' => $this->client->email])->assertSessionHasErrors('email');
        $this->post(route('reseller.customers.store'), ['name' => 'Mina', 'email' => 'mina@example.com', 'role' => 'admin', 'reseller_discount' => 90])->assertSessionHasNoErrors();

        $mina = User::query()->where('email', 'mina@example.com')->firstOrFail();
        $this->assertSame($this->reseller->id, $mina->reseller_id);
        $this->assertFalse($mina->isReseller());
        $this->assertFalse($mina->isStaff());
        $mail = Notification::sent($mina, AccountMade::class)->sole()->toMail($mina);
        $this->assertStringContainsString('Rafi Host', $mail->subject);
        $this->get(route('reseller.customers.show', $mina))->assertInertia(fn (Assert $page) => $page->where('customer.has_login', false));
        $this->post(route('reseller.customers.invite', $mina))->assertSessionHasNoErrors();
        Notification::assertSentToTimes($mina, AccountMade::class, 2);

        auth()->logout();
        $token = Password::broker()->createToken($mina);
        $this->post(route('password.update'), ['token' => $token, 'email' => $mina->email, 'password' => 'A-good-pass-91', 'password_confirmation' => 'A-good-pass-91'])->assertSessionHasNoErrors();
        $this->assertTrue($mina->refresh()->hasVerifiedEmail());

        $this->actingAs($this->reseller)->post(route('reseller.customers.invite', $mina))->assertSessionHasErrors('invite');
    }

    public function test_an_order_is_for_the_customer_and_the_bill_for_the_reseller(): void
    {
        $this->sell(['total' => 100000])->assertSessionHasErrors('order');
        $this->sell(['items' => [$this->item(['resale' => '9.999'])]])->assertSessionHasErrors('items.0.resale');
        $this->sell(['items' => []])->assertSessionHasErrors('items');
        $this->sell(customer: $this->client)->assertNotFound();

        $this->sell()->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $this->assertSame($this->reseller->id, $invoice->user_id);
        $this->assertSame(75000, $invoice->total);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        Notification::assertNotSentTo($this->customer, InvoiceCreated::class);

        $this->credit(75000);
        app(PaymentRecorder::class)->payWithCredit($invoice);
        $service = Service::query()->sole();
        $this->assertSame([$this->customer->id, $this->reseller->id, 75000, 90000], [$service->user_id, $service->reseller_id, $service->amount, $service->resale_amount]);
    }

    public function test_enough_credit_pays_at_once(): void
    {
        $service = $this->sold();

        $this->assertSame(ServiceStatus::Active, $service->status);
        $this->assertSame(0, app(CreditLedger::class)->balance($this->reseller, Currency::BDT));
        Http::assertSent(fn (Request $request) => ($request['email'] ?? null) === $this->customer->email);
        $this->get(route('reseller.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts.active', 1)->where('months.0', ['currency' => 'BDT', 'cost' => 75000, 'sales' => 90000, 'unpriced' => 0]));
        $this->get(route('reseller.services.index', ['search' => 'Nila']))->assertInertia(fn (Assert $page) => $page->has('services.data', 1));
        $this->get(route('reseller.services.index', ['search' => 'Nobody']))->assertInertia(fn (Assert $page) => $page->has('services.data', 0));
        $this->get(route('orders.show', Invoice::query()->sole()->order_id))->assertOk();
    }

    public function test_one_customer_gets_several_packages_in_one_order(): void
    {
        Setting::write(['one_per_type' => '0']);
        $big = $this->biggerPlan();
        // 750 twice and 1500.
        $this->credit(300000);
        $this->sell(['items' => array_fill(0, 11, $this->item())])->assertSessionHasErrors('items');
        $this->sell(['total' => 300000, 'items' => [$this->item(), $this->item(['resale' => null]), $this->item(['plan' => $big->id, 'resale' => '2000'])]])->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::Paid, Invoice::query()->sole()->status);
        foreach (OrderItem::query()->get() as $item) {
            app()->call([new FulfilOrderItem($item), 'handle']);
        }
        $services = Service::query()->orderBy('id')->get();
        $this->assertSame([[$this->customer->id, 90000], [$this->customer->id, null], [$this->customer->id, 200000]], $services->map(fn (Service $service) => [$service->user_id, $service->resale_amount])->all());
        $this->assertTrue($services->every(fn (Service $service) => $service->status === ServiceStatus::Active));
        // dPanel allows each email once.
        $this->assertCount(3, $services->map->panelEmail()->unique());
        $this->get(route('reseller.customers.show', $this->customer))->assertInertia(fn (Assert $page) => $page->has('services', 3));
    }

    public function test_billing_details_are_needed_first(): void
    {
        $this->reseller->profile()->delete();
        $this->reseller->unsetRelation('profile');

        $this->actingAs($this->reseller)->get(route('reseller.orders.create', $this->customer))->assertInertia(fn (Assert $page) => $page->where('needs_details', true));
        $this->sell()->assertSessionHasErrors('order');
    }

    public function test_the_customer_never_sees_what_the_reseller_pays(): void
    {
        $service = $this->sold();
        $this->biggerPlan();
        $renewal = app(ServiceRenewer::class)->invoice($service);
        $this->assertNotNull($renewal);
        $this->assertSame($this->reseller->id, $renewal->user_id);

        $this->actingAs($this->customer)->get(route('services.show', $service))->assertDontSee('75000')->assertDontSee($renewal->number)->assertInertia(fn (Assert $page) => $page
            ->where('service.amount', 90000)->where('service.sold_by', 'Rafi Host')->where('renewal', null)->has('upgrades', 0)->has('invoices', 0)
            ->missing('auth.user.reseller_id'));
        $this->get(route('services.index'))->assertDontSee('75000')->assertInertia(fn (Assert $page) => $page->where('services.data.0.amount', 90000));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('75000');
        $this->get(route('invoices.show', $renewal))->assertNotFound();
        $this->post(route('services.upgrade', $service), ['plan' => 1, 'total' => 0])->assertSessionHasErrors('service');

        app(ServiceManager::class)->suspendForInvoice($service, $renewal);
        $this->get(route('services.show', $service))->assertDontSee($renewal->number)->assertInertia(fn (Assert $page) => $page
            ->where('service.suspend_reason', null)->where('is_suspended_for_payment', false));
        $mail = Notification::sent($this->customer, ServiceChanged::class)->last()->toMail($this->customer);
        $this->assertStringNotContainsString($renewal->number, (string) $mail->render());
        $this->assertStringContainsString('Rafi Host', (string) $mail->render());
        $this->actingAs($this->reseller)->get(route('reseller.services.show', $service))->assertInertia(fn (Assert $page) => $page->has('unpaid', 1)->where('can.restore', false));
    }

    public function test_the_reseller_manages_only_hosting_they_pay_for(): void
    {
        $service = $this->sold();
        $other = User::factory()->create();
        $other->forceFill(['reseller_discount' => 10])->save();

        $this->actingAs($other)->get(route('reseller.services.show', $service))->assertNotFound();
        $this->get(route('reseller.customers.show', $this->customer))->assertNotFound();
        foreach (['login', 'upgrade', 'suspend', 'restore', 'terminate'] as $action) {
            $this->post(route("reseller.services.{$action}", $service))->assertNotFound();
        }
        $this->put(route('reseller.services.price', $service), ['resale' => '1'])->assertNotFound();

        $this->actingAs($this->reseller)->post(route('reseller.services.login', $service))->assertRedirect('https://panel.test/whmcs/sso/abc');
        $this->put(route('reseller.services.price', $service), ['resale' => '1200.50'])->assertSessionHasNoErrors();
        $this->assertSame(120050, $service->refresh()->resale_amount);
        $this->put(route('reseller.services.price', $service), ['resale' => ''])->assertSessionHasNoErrors();
        $this->assertNull($service->refresh()->resale_amount);
        $this->actingAs($this->customer)->get(route('services.show', $service))->assertInertia(fn (Assert $page) => $page->where('service.amount', null));

        $this->actingAs($this->reseller)->post(route('reseller.services.terminate', $service))->assertSessionHasErrors('confirm');
        $this->post(route('reseller.services.terminate', $service), ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Terminated, $service->refresh()->status);
        $this->post(route('reseller.services.restore', $service))->assertSessionHasErrors('service');
        $this->post(route('reseller.services.terminate', $service), ['confirm' => '1'])->assertSessionHasErrors('service');
    }

    public function test_the_reseller_opens_only_what_they_suspended(): void
    {
        $service = $this->sold();
        $this->post(route('reseller.services.suspend', $service), ['reason' => 'Not paid to us'])->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Suspended, $service->refresh()->status);
        $this->post(route('reseller.services.restore', $service))->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);

        app(ServiceManager::class)->suspend($service, $this->admin, 'Spam');
        $this->post(route('reseller.services.restore', $service))->assertSessionHasErrors('service');
        $this->assertSame(ServiceStatus::Suspended, $service->refresh()->status);
    }

    public function test_an_upgrade_has_the_discount_and_goes_to_the_reseller(): void
    {
        $service = $this->sold();
        $big = $this->biggerPlan();

        // The whole month is left: the difference of 1500 and 750.
        $this->get(route('reseller.services.show', $service))->assertInertia(fn (Assert $page) => $page->where('upgrades.0.amount', 150000)->where('upgrades.0.total', 75000));
        $this->post(route('reseller.services.upgrade', $service), ['plan' => $big->id, 'total' => 75000])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $this->assertSame([$this->reseller->id, 75000], [$invoice->user_id, $invoice->total]);
        $this->assertSame($this->customer->id, $invoice->order?->customer_id);
    }

    public function test_a_new_owner_outside_the_reseller_pays_for_themselves(): void
    {
        $service = $this->sold();
        $sister = User::factory()->create();
        $sister->forceFill(['reseller_id' => $this->reseller->id])->save();

        app(ServiceManager::class)->changeOwner($service, $sister, $this->admin, null);
        $this->assertSame($this->reseller->id, $service->refresh()->reseller_id);
        app(ServiceManager::class)->changeOwner($service, $this->client, $this->admin, null);
        $this->assertNull($service->refresh()->reseller_id);
        $this->assertNull($service->resale_amount);
    }
}
