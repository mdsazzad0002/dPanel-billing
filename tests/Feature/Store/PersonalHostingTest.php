<?php

namespace Tests\Feature\Store;

use App\Enums\Currency;
use App\Enums\RefundTo;
use App\Enums\ServiceStatus;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceUsageDay;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\GiftReceived;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\PaymentRecorder;
use App\Services\Billing\Refunder;
use App\Services\Billing\ServiceUpgrader;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

/** One package of each type, hosting for somebody else, references, and the usage graph. */
class PersonalHostingTest extends BillingTestCase
{
    private function pay(Invoice $invoice): void
    {
        app(PaymentRecorder::class)->record($invoice, $this->admin, $invoice->balance(), null, null);
    }

    private function plan(string $name, string $category, int $amount): Plan
    {
        $plan = Plan::factory()->create(['name' => $name, 'category' => $category]);
        $plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => $amount]);
        $plan->servers()->attach(Server::query()->sole());

        return $plan;
    }

    /** @return array<string, string> */
    private function gift(string $email = 'Mina@Example.com'): array
    {
        return ['is_gift' => '1', 'gift_name' => 'Mina', 'gift_email' => $email];
    }

    public function test_a_person_has_one_package_of_each_type(): void
    {
        $invoice = $this->invoice();
        // An order that is not paid counts too.
        $this->order()->assertSessionHasErrors('order');
        $this->get(route('checkout.show', $this->plan))->assertInertia(fn (Assert $page) => $page->where('held_type', 'Web hosting'));
        $this->pay($invoice);
        $this->order()->assertSessionHasErrors('order');

        $business = $this->plan('Business', 'business', 100000);
        $this->get(route('checkout.show', $business))->assertInertia(fn (Assert $page) => $page->where('held_type', null));
        $this->plan = $business;
        $this->order()->assertSessionHasNoErrors();

        // What is closed is not in the way.
        $this->plan = Plan::query()->where('name', 'Basic')->firstOrFail();
        Service::query()->sole()->update(['status' => ServiceStatus::Terminated]);
        $this->order()->assertSessionHasNoErrors();
    }

    public function test_a_cart_takes_one_of_a_type(): void
    {
        $bigger = $this->plan('Bigger', 'shared', 150000);
        $business = $this->plan('Business', 'business', 100000);
        $this->post(route('cart.plan', $this->plan));
        $this->post(route('cart.plan', $bigger));
        $this->post(route('cart.plan', $business));

        $this->get(route('cart.index'))->assertInertia(fn (Assert $page) => $page->has('lines', 2));
    }

    public function test_the_rule_can_be_turned_off(): void
    {
        $settings = ['company_name' => 'Demo', 'referral_percent' => '10'];
        $this->actingAs($this->admin)->put(route('admin.settings.update'), $settings + ['one_per_type' => '0'])->assertSessionHasNoErrors();
        $this->order()->assertSessionHasNoErrors();
        $this->order()->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->put(route('admin.settings.update'), ['referral_percent' => '51'] + $settings)->assertSessionHasErrors('referral_percent');
    }

    public function test_an_upgrade_goes_to_a_type_they_do_not_have_yet(): void
    {
        $this->pay($this->invoice());
        $service = Service::query()->sole();
        $service->update(['status' => ServiceStatus::Active, 'activated_at' => now(), 'next_due_at' => now()->addMonth()]);
        $this->plan('Bigger', 'shared', 150000);
        $business = $this->plan('Business', 'business', 180000);
        $names = fn () => app(ServiceUpgrader::class)->options($service->refresh())->map(fn (array $option) => $option['plan']->name)->all();
        $this->assertSame(['Bigger', 'Business'], $names());

        $this->plan = $business;
        $this->order(['total' => 180000])->assertSessionHasNoErrors();
        $this->assertSame(['Bigger'], $names());
    }

    public function test_hosting_for_somebody_else_is_theirs(): void
    {
        $this->pay($this->invoice());
        $this->order($this->gift($this->client->email))->assertSessionHasErrors('order');
        $this->order(['is_gift' => '1'])->assertSessionHasErrors(['gift_name', 'gift_email']);

        $this->order($this->gift())->assertSessionHasNoErrors();
        $invoice = Invoice::query()->latest('id')->firstOrFail();
        // Not before it is paid: anyone can type any address.
        $this->assertFalse(User::query()->where('email', 'mina@example.com')->exists());
        $this->order($this->gift())->assertSessionHasErrors('order');
        $this->pay($invoice);

        $mina = User::query()->where('email', 'mina@example.com')->firstOrFail();
        $service = Service::query()->latest('id')->firstOrFail();
        $this->assertSame([$mina->id, null], [$service->user_id, $service->reseller_id]);
        $this->assertSame($this->client->id, $mina->referred_by);
        $mail = Notification::sent($mina, GiftReceived::class)->sole()->toMail($mina);
        $this->assertStringContainsString('reset-password', $mail->actionUrl);

        // The buyer paid, and that is all.
        $this->actingAs($this->client)->get(route('services.show', $service))->assertNotFound();
        $this->post(route('services.login', $service))->assertNotFound();
        $this->get(route('reseller.index'))->assertForbidden();
        $this->get(route('orders.show', $invoice->order_id))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.target_id', null)->where('items.0.is_gift', true)->where('items.0.what', 'Hosting for Mina'));
        $mina->markEmailAsVerified();
        $this->actingAs($mina)->get(route('services.show', $service))->assertOk();
        $this->get(route('invoices.show', $invoice))->assertNotFound();
        $this->order()->assertSessionHasErrors('order');
        $this->actingAs($this->admin)->get(route('admin.orders.show', $invoice->order_id))->assertInertia(fn (Assert $page) => $page->where('items.0.target_id', $service->id));
    }

    public function test_a_gift_to_somebody_with_an_account(): void
    {
        $friend = User::factory()->create();
        $this->order($this->gift($friend->email))->assertSessionHasNoErrors();
        $this->pay(Invoice::query()->sole());

        $this->assertSame($friend->id, Service::query()->sole()->user_id);
        $this->assertNull($friend->refresh()->referred_by);
        $this->assertStringContainsString('/services', Notification::sent($friend, GiftReceived::class)->sole()->toMail($friend)->actionUrl);
    }

    public function test_a_reference_earns_credit_once(): void
    {
        Setting::write(['referral_percent' => '10']);
        $link = '';
        $this->actingAs($this->client)->get(route('references'))->assertInertia(function (Assert $page) use (&$link): void {
            $link = $page->where('percent', 10)->toArray()['props']['link'];
        });
        auth()->logout();

        $code = $this->client->refresh()->referral_code;
        $this->assertStringEndsWith("?ref={$code}", $link);
        $this->get($link)->assertCookie('reference', $code);
        $this->withCookie('reference', $code)->post(route('register.store'), ['name' => 'New', 'email' => 'new@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasNoErrors();
        $new = User::query()->where('email', 'new@example.com')->firstOrFail();
        $this->assertSame($this->client->id, $new->referred_by);
        $new->markEmailAsVerified();

        $balance = fn () => app(CreditLedger::class)->balance($this->client, Currency::BDT);
        $this->order(user: $new)->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $this->assertSame(0, $balance());
        $this->pay($invoice);
        $this->assertSame(10000, $balance());

        $this->plan = $this->plan('Business', 'business', 100000);
        $this->order(user: $new)->assertSessionHasNoErrors();
        $this->pay(Invoice::query()->latest('id')->firstOrFail());
        $this->assertSame(10000, $balance());
        $this->actingAs($this->client)->get(route('references'))->assertInertia(fn (Assert $page) => $page->has('people.data', 1)->where('people.data.0.has_ordered', true)->missing('people.data.0.email'));

        // Money back, credit back: as far as it is not used.
        app(CreditLedger::class)->change($this->client, Currency::BDT, -4000, 'Used');
        $payment = $invoice->payments()->sole();
        app(Refunder::class)->refund($payment, $this->admin, $payment->amount, RefundTo::Outside, null);
        $this->assertSame(0, $balance());
    }

    public function test_without_a_reward_a_reference_earns_nothing(): void
    {
        $new = User::factory()->create();
        $new->forceFill(['referred_by' => $this->client->id])->save();
        $this->order(user: $new);
        $this->pay(Invoice::query()->sole());

        $this->assertSame(0, $this->client->credits()->count());
    }

    public function test_usage_is_kept_for_the_graph(): void
    {
        $this->travelTo('2027-06-10 12:00:00');
        $this->pay($this->invoice());
        $service = Service::query()->sole();
        $service->update(['status' => ServiceStatus::Active]);
        $used = 100;
        Http::fake(['*/api/whmcs/v1/usage' => function () use ($service, &$used) {
            return Http::response(['ok' => true, 'accounts' => [['external_id' => $service->external_id, 'sampled_at' => now()->toIso8601String(), 'resources' => [
                ['key' => 'disk', 'label' => 'Disk', 'used' => $used, 'limit' => 5120, 'unit' => 'MB', 'percent' => 2],
                ['key' => 'bandwidth', 'label' => 'Bandwidth (month)', 'used' => null, 'limit' => null, 'unit' => 'MB', 'percent' => null],
            ]]]]);
        }]);
        ServiceUsageDay::query()->create(['service_id' => $service->id, 'day' => '2025-01-01', 'disk_mb' => 1]);

        $this->artisan('billing:record-usage')->assertSuccessful();
        $used = 150;
        $this->artisan('billing:record-usage')->assertSuccessful();
        $this->travel(1)->days();
        $used = 200;

        $this->actingAs($this->client)->get(route('services.show', $service))->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $page) => $page->where('usage.history', [
                ['day' => '2027-06-10', 'disk' => 150, 'bandwidth' => null], ['day' => '2027-06-11', 'disk' => 200, 'bandwidth' => null],
            ])));
        $this->assertSame(2, ServiceUsageDay::query()->count());
    }
}
