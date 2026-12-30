<?php

namespace Tests\Feature\Admin;

use App\Enums\Currency;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Models\ClientProfile;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\Tld;
use App\Models\User;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\ServerPicker;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

/** What was added by mistake can go, and what was moved by hand can be changed. */
class CorrectRecordsTest extends BillingTestCase
{
    private Server $old;

    private Server $new;

    /** @var list<array<string, mixed>> */
    private array $accounts = [];

    /** @var list<array<string, mixed>> what dPanel was asked to connect */
    private array $adopted = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->old = Server::query()->firstOrFail();
        $this->new = $this->addServer(['name' => 'Second']);
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/inventory')) {
                return Http::response(['ok' => true, 'accounts' => $this->accounts, 'websites' => [], 'plans' => []]);
            }
            $this->assertStringEndsWith('/account/adopt', $request->url());
            $this->adopted[] = $request->data();

            return Http::response(['ok' => true, 'account' => ['suspended' => false]]);
        });
        $this->actingAs($this->admin);
    }

    private function account(int $id, string $email): void
    {
        $this->accounts[] = ['user_id' => $id, 'name' => 'Name', 'email' => $email, 'role' => 'general', 'external_id' => null, 'plan_slug' => null, 'status' => 'active', 'delete_after' => null, 'websites' => 1];
    }

    private function latest(): Invoice
    {
        return Invoice::query()->latest('id')->firstOrFail();
    }

    /** Ordered, with its invoice. */
    private function hosting(OrderStatus $status = OrderStatus::Paid, ?User $user = null): Service
    {
        $this->order([], $user);
        $invoice = $this->latest();
        $item = OrderItem::query()->where('order_id', $invoice->order_id)->sole();
        $service = new Service([
            'plan_id' => $this->plan->id, 'server_id' => $this->old->id, 'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT',
            'amount' => 100000, 'status' => ServiceStatus::Active, 'external_id' => "item-{$item->id}", 'panel_user_id' => 5, 'next_due_at' => now()->addDays(10)->startOfSecond(),
        ]);
        $service->user_id = $invoice->user_id;
        $service->save();
        $item->update(['service_id' => $service->id, 'server_id' => $this->old->id]);
        if ($status === OrderStatus::Paid) {
            $invoice->order?->update(['status' => $status]);
            $invoice->update(['status' => InvoiceStatus::Paid]);
        }
        $this->actingAs($this->admin);

        return $service;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(Service $service, array $changes = []): array
    {
        return $changes + ['server_id' => $service->server_id, 'external_id' => $service->external_id, 'panel_user_id' => $service->panel_user_id, 'package_slug' => $service->package_slug, 'amount' => '1000.00', 'next_due_at' => $service->next_due_at?->toDateString(), 'status' => $service->status->value];
    }

    private function places(Server $server): int
    {
        return OrderItem::holdingPlace()->where('server_id', $server->id)->count();
    }

    public function test_only_administrators_can_do_this(): void
    {
        $service = $this->hosting();
        $this->actingAs($this->client);
        $this->put(route('admin.services.update', $service), $this->form($service))->assertForbidden();
        $this->delete(route('admin.services.destroy', $service), ['confirm' => 'DELETE'])->assertForbidden();
        $this->delete(route('admin.invoices.destroy', $this->latest()), ['confirm' => 'DELETE'])->assertForbidden();
        $this->delete(route('admin.customers.destroy', $this->client), ['confirm' => 'DELETE'])->assertForbidden();
        $this->delete(route('admin.customers.clean'), ['confirm' => 'DELETE'])->assertForbidden();
        $this->post(route('admin.servers.revoke.moved', $this->old), ['to_server_id' => $this->new->id])->assertForbidden();
        $this->delete(route('admin.servers.revoke.forget', $this->old), ['confirm' => 'DELETE'])->assertForbidden();
        $this->assertModelExists($service);
    }

    public function test_nothing_goes_without_the_word(): void
    {
        $service = $this->hosting();
        $this->delete(route('admin.services.destroy', $service))->assertSessionHasErrors('confirm');
        $this->delete(route('admin.invoices.destroy', $this->latest()), ['confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->delete(route('admin.customers.destroy', $this->client))->assertSessionHasErrors('confirm');
        $this->delete(route('admin.customers.clean'))->assertSessionHasErrors('confirm');
        $this->delete(route('admin.servers.revoke.forget', $this->old))->assertSessionHasErrors('confirm');
        $this->assertModelExists($service);
    }

    public function test_hosting_goes_and_its_paid_invoice_stays(): void
    {
        $service = $this->hosting();
        $this->delete(route('admin.services.destroy', $service), ['confirm' => 'DELETE'])->assertSessionHasNoErrors()->assertRedirect(route('admin.services.index'));

        $this->assertModelMissing($service);
        $this->assertSame(InvoiceStatus::Paid, $this->latest()->status);
        $this->assertSame(0, $this->places($this->old));
        $this->assertFalse($this->old->isInUse());
        Http::assertNothingSent();
        $this->get(route('admin.invoices.show', $this->latest()))->assertOk();
        $this->order()->assertSessionHasNoErrors();
    }

    public function test_an_unpaid_invoice_of_deleted_hosting_is_cancelled(): void
    {
        $service = $this->hosting(OrderStatus::Pending);
        $this->delete(route('admin.services.destroy', $service), ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Cancelled, $this->latest()->status);
    }

    public function test_hosting_goes_with_its_invoices(): void
    {
        $service = $this->hosting();
        $this->delete(route('admin.services.destroy', $service), ['confirm' => 'DELETE', 'with_invoices' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], [Service::query()->count(), Invoice::query()->count(), Order::query()->count()]);
    }

    public function test_hosting_that_is_being_moved_stays(): void
    {
        $service = $this->hosting();
        $transfer = new ServiceTransfer;
        $transfer->forceFill(['service_id' => $service->id, 'user_id' => $service->user_id, 'from_server_id' => $this->old->id, 'to_server_id' => $this->new->id, 'status' => 'running', 'package_slug' => 'starter'])->save();

        $this->delete(route('admin.services.destroy', $service), ['confirm' => 'DELETE'])->assertSessionHasErrors('service');
        $this->put(route('admin.services.update', $service), $this->form($service, ['server_id' => $this->new->id]))->assertSessionHasErrors('service');
        $this->delete(route('admin.customers.destroy', $this->client), ['confirm' => 'DELETE'])->assertSessionHasErrors('confirm');
        $this->assertSame($this->old->id, $service->refresh()->server_id);
    }

    public function test_an_invoice_goes_and_its_hosting_keeps_its_place(): void
    {
        $service = $this->hosting();
        $invoice = $this->latest();
        $this->delete(route('admin.invoices.destroy', $invoice), ['confirm' => 'DELETE'])->assertSessionHasNoErrors()->assertRedirect(route('admin.invoices.index'));
        $this->assertModelMissing($invoice);
        $this->assertModelExists($service);
        $this->assertSame(1, $this->places($this->old));
        $this->get(route('admin.services.show', $service))->assertOk();
    }

    public function test_an_unpaid_order_goes_with_its_invoice(): void
    {
        $this->order();
        $this->actingAs($this->admin)->delete(route('admin.invoices.destroy', $this->latest()), ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [Order::query()->count(), OrderItem::query()->count()]);
    }

    public function test_an_invoice_refunded_as_credit_that_is_spent_stays(): void
    {
        $this->order();
        $invoice = $this->latest();
        $payment = $invoice->payments()->forceCreate(['invoice_id' => $invoice->id, 'gateway' => 'manual', 'reference' => 'r-1', 'status' => 'completed', 'amount' => 100000, 'currency' => 'BDT']);
        $ledger = app(CreditLedger::class);
        DB::table('credits')->insert(['user_id' => $this->client->id, 'payment_id' => $payment->id, 'currency' => 'BDT', 'amount' => 5000, 'reason' => 'Refund', 'created_at' => now()]);
        DB::table('credits')->insert(['user_id' => $this->client->id, 'payment_id' => null, 'currency' => 'BDT', 'amount' => -5000, 'reason' => 'Spent', 'created_at' => now()]);
        $this->actingAs($this->admin)->delete(route('admin.invoices.destroy', $invoice), ['confirm' => 'DELETE'])->assertSessionHasErrors('confirm');
        $this->assertModelExists($invoice);

        DB::table('credits')->whereNull('payment_id')->delete();
        $this->delete(route('admin.invoices.destroy', $invoice), ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame(0, $ledger->balance($this->client, Currency::from('BDT')));
    }

    public function test_a_customer_goes_with_everything_and_nobody_else_does(): void
    {
        $other = User::factory()->create();
        $kept = $this->hosting(user: $other);
        $this->hosting(user: $this->client);
        ClientProfile::query()->updateOrCreate(['user_id' => $this->client->id]);

        $this->delete(route('admin.customers.destroy', $this->client), ['confirm' => 'DELETE'])->assertSessionHasNoErrors()->assertRedirect(route('admin.customers.index'));
        $this->assertModelMissing($this->client);
        foreach (['services', 'invoices', 'orders', 'client_profiles'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $this->client->id)->count(), $table);
        }
        $this->assertModelExists($kept);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_administrators_and_staff_cannot_be_deleted(): void
    {
        foreach ([$this->admin, User::factory()->admin()->create()] as $user) {
            $this->delete(route('admin.customers.destroy', $user), ['confirm' => 'DELETE'])->assertSessionHasErrors('confirm');
            $this->assertModelExists($user);
        }
    }

    public function test_data_without_its_customer_is_shown_and_goes(): void
    {
        $gone = User::factory()->create();
        $kept = $this->hosting(user: $this->client);
        $this->hosting(user: $gone);
        $this->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->where('orphans', []));
        DB::statement('PRAGMA defer_foreign_keys = ON');
        foreach (['services', 'invoices', 'orders'] as $table) {
            DB::table($table)->where('user_id', $gone->id)->update(['user_id' => 999]);
        }

        $this->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->where('orphans.services', 1)->where('orphans.invoices', 1)->where('orphans.orders', 1)->missing('orphans.tickets')->etc());
        $this->delete(route('admin.customers.clean'), ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame([$kept->id], Service::query()->pluck('id')->all());
        $this->assertSame([$this->client->id], Invoice::query()->pluck('user_id')->all());
    }

    public function test_hosting_moved_by_hand_is_connected_on_the_new_server(): void
    {
        $service = $this->hosting();
        $this->account(41, 'somebody@example.com');
        $this->account(42, strtoupper($this->client->email));
        $this->put(route('admin.services.update', $service), $this->form($service, ['server_id' => $this->new->id, 'panel_user_id' => null, 'connect' => '1']))->assertSessionHasNoErrors();

        $service->refresh();
        $this->assertSame([$this->new->id, 42], [$service->server_id, $service->panel_user_id]);
        $this->assertSame([42, $service->external_id], [$this->adopted[0]['user_id'], $this->adopted[0]['external_id']]);
        $this->assertSame([0, 1], [$this->places($this->old), $this->places($this->new)]);
        $this->assertFalse($this->old->isInUse());
        $this->assertStringContainsString('Second', (string) $service->events()->where('action', 'corrected')->sole()->note);
    }

    public function test_without_an_account_there_nothing_changes(): void
    {
        $service = $this->hosting();
        $this->put(route('admin.services.update', $service), $this->form($service, ['server_id' => $this->new->id, 'connect' => '1']))->assertSessionHasErrors('service');
        $this->assertSame([$this->old->id, 5], [$service->refresh()->server_id, $service->panel_user_id]);
        $this->assertSame([], $this->adopted);
    }

    public function test_details_change_without_asking_a_server(): void
    {
        $service = $this->hosting();
        $this->put(route('admin.services.update', $service), $this->form($service, ['server_id' => $this->new->id, 'panel_user_id' => 9, 'amount' => '750.50', 'next_due_at' => '2031-05-06', 'status' => 'suspended', 'package_slug' => 'big']))->assertSessionHasNoErrors();
        $service->refresh();
        $this->assertSame([$this->new->id, 9, 75050, '2031-05-06', ServiceStatus::Suspended, 'big'], [$service->server_id, $service->panel_user_id, $service->amount, $service->next_due_at?->toDateString(), $service->status, $service->package_slug]);
        Http::assertNothingSent();
    }

    public function test_saving_the_same_leaves_no_trace(): void
    {
        $service = $this->hosting();
        $due = $service->next_due_at;
        $this->put(route('admin.services.update', $service), $this->form($service))->assertSessionHasNoErrors();
        $this->assertTrue($service->refresh()->next_due_at?->equalTo($due));
        $this->assertSame(0, $service->events()->count());
    }

    public function test_the_external_id_of_other_hosting_is_refused(): void
    {
        $service = $this->hosting();
        $other = $this->hosting(user: User::factory()->create());
        $this->put(route('admin.services.update', $service), $this->form($service, ['external_id' => $other->external_id]))->assertSessionHasErrors('external_id');
    }

    public function test_a_whole_server_was_moved_by_hand(): void
    {
        $other = User::factory()->create();
        $missing = $this->hosting(user: $other);
        $service = $this->hosting(user: $this->client);
        $this->order([], User::factory()->create());
        $waiting = OrderItem::query()->latest('id')->firstOrFail();
        $waiting->update(['server_id' => $this->old->id]);
        $this->account(42, $this->client->email);
        $this->actingAs($this->admin);

        $this->post(route('admin.servers.revoke.moved', $this->old), ['to_server_id' => $this->new->id, 'connect' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([$this->new->id, 42], [$service->refresh()->server_id, $service->panel_user_id]);
        $this->assertSame($this->old->id, $missing->refresh()->server_id);
        $this->assertSame($this->new->id, $waiting->refresh()->server_id);

        $this->post(route('admin.servers.revoke.moved', $this->old), ['to_server_id' => $this->new->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->new->id, null], [$missing->refresh()->server_id, $missing->panel_user_id]);
        $this->assertFalse($this->old->isInUse());
        $this->assertTrue(app(ServerPicker::class)->hasRoom($this->old));
    }

    public function test_two_accounts_of_one_customer_are_not_mixed_up(): void
    {
        $first = $this->hosting();
        $second = $first->replicate(['external_id'])->forceFill(['external_id' => 'second']);
        $second->save();
        $this->account(42, $this->client->email);
        $this->post(route('admin.servers.revoke.moved', $this->old), ['to_server_id' => $this->new->id, 'connect' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->adopted);
        $this->assertSame([$this->new->id, $this->old->id], [$first->refresh()->server_id, $second->refresh()->server_id]);
    }

    public function test_all_hosting_of_a_server_goes(): void
    {
        $this->hosting(user: $this->client);
        $this->hosting(user: User::factory()->create());
        $this->get(route('admin.servers.revoke.show', $this->old))->assertInertia(fn (Assert $page) => $page->has('others', 1)->where('can_remove', false));
        $this->delete(route('admin.servers.revoke.forget', $this->old), ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame(0, Service::query()->count());
        $this->assertFalse($this->old->isInUse());
    }

    public function test_a_domain_is_changed_and_goes(): void
    {
        $tld = Tld::query()->create(['name' => 'com', 'registrar' => 'manual']);
        $domain = new Domain(['tld_id' => $tld->id, 'name' => 'example.com', 'registrar' => 'manual', 'status' => DomainStatus::Active, 'currency' => 'BDT', 'expires_at' => now()->addYear()]);
        $domain->claim = 'example.com';
        $domain->user_id = $this->client->id;
        $domain->save();

        $this->get(route('admin.domains.show', $domain))->assertInertia(fn (Assert $page) => $page->where('registrar_key', 'manual')->has('registrars'));
        $this->put(route('admin.domains.update', $domain), ['registrar' => 'nobody', 'status' => 'active'])->assertSessionHasErrors('registrar');
        $this->put(route('admin.domains.update', $domain), ['registrar' => 'manual', 'status' => 'closed', 'expires_at' => '2031-05-06'])->assertSessionHasNoErrors();
        $domain->refresh();
        $this->assertSame([DomainStatus::Closed, null, '2031-05-06'], [$domain->status, $domain->claim, $domain->expires_at?->toDateString()]);

        $this->put(route('admin.domains.update', $domain), ['registrar' => 'manual', 'status' => 'active', 'expires_at' => '2031-05-06'])->assertSessionHasNoErrors();
        $this->assertSame('example.com', $domain->refresh()->claim);
        $this->delete(route('admin.domains.destroy', $domain))->assertSessionHasErrors('confirm');
        $this->delete(route('admin.domains.destroy', $domain), ['confirm' => 'DELETE'])->assertSessionHasNoErrors()->assertRedirect(route('admin.domains.index'));
        $this->assertModelMissing($domain);
    }
}
