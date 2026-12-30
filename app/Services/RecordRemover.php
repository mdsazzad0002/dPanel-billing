<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Enums\UserRole;
use App\Models\ClientProfile;
use App\Models\Credit;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\BillingException;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\PaymentRecorder;
use App\Services\Domains\DomainManager;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Deletes what was added by mistake, for good. Only here: no server and no
 * registrar is told, and nobody gets an email. What is real is terminated,
 * closed or cancelled instead, so that its history stays.
 */
class RecordRemover
{
    /** Everything that belongs to a customer, with their number in `user_id`. */
    private const OWNED = [
        'services' => Service::class, 'domains' => Domain::class, 'invoices' => Invoice::class, 'orders' => Order::class,
        'tickets' => Ticket::class, 'credits' => Credit::class, 'profiles' => ClientProfile::class,
    ];

    public function __construct(private readonly PaymentRecorder $payments, private readonly CreditLedger $credits, private readonly ServiceManager $services, private readonly DomainManager $domains) {}

    /** Its invoices go too, or stay as they are; unpaid ones are cancelled then. */
    public function service(Service $service, bool $withInvoices): void
    {
        $this->services->exclusively($service, fn (Service $service) => DB::transaction(function () use ($service, $withInvoices): void {
            $this->mustNotMove([$service->id]);
            $items = OrderItem::query()->where('service_id', $service->id);
            $orders = $this->ids($items, 'order_id');
            // One without its service would hold a place on the server for ever.
            $items->delete();
            $this->invoicesOf($orders, $withInvoices);
            $service->delete();
        }));
    }

    public function domain(Domain $domain, bool $withInvoices): void
    {
        $this->domains->exclusively($domain, fn (Domain $domain) => DB::transaction(function () use ($domain, $withInvoices): void {
            $orders = $this->ids(DomainOrder::query()->where('domain_id', $domain->id), 'order_id');
            DomainOrder::query()->where('domain_id', $domain->id)->delete();
            $this->invoicesOf($orders, $withInvoices);
            $domain->delete();
        }));
    }

    /** With its payments and its order. Hosting and domains that came from it stay. */
    public function invoice(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $user = User::query()->lockForUpdate()->find($invoice->user_id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $payments = $this->ids($invoice->payments(), 'id');
            if ($user !== null) {
                // Credit that paid it comes back; credit that it was refunded to goes.
                foreach (Credit::query()->whereIn('payment_id', $payments)->toBase()->selectRaw('currency, sum(amount) as total')->groupBy('currency')->pluck('total', 'currency') as $currency => $total) {
                    if ($this->credits->balance($user, Currency::from((string) $currency)) < (int) $total) {
                        throw new BillingException(__('Invoice :number was refunded as credit, and the customer has used that credit. Give the credit back first.', ['number' => $invoice->number]));
                    }
                }
            }
            $this->deleteInvoices([$invoice->id], $payments);
            // The order of hosting that is still there counts its place on the server.
            Order::query()->whereKey($invoice->order_id)
                ->whereDoesntHave('items', fn (Builder $query) => $query->where('kind', OrderItemKind::New)->whereNotNull('service_id'))->delete();
        });
    }

    /** The account and all that belongs to it. */
    public function customer(User $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer = $this->credits->lock($customer->id);
            if ($customer->role !== UserRole::Client) {
                throw new BillingException(__('Only customers can be deleted here, not administrators and staff.'));
            }
            $this->deleteOwned([$customer->id]);
            $customer->delete();
        });
    }

    /**
     * What is left of accounts that are gone. The database refuses to delete
     * such an account, but a table can be emptied without asking it. The next
     * customer with the same number would get all this.
     *
     * @return array<string, int> how many, without those that are empty
     */
    public function orphans(): array
    {
        $counts = [];
        foreach (self::OWNED as $name => $model) {
            $counts[$name] = $this->ownerless($model)->count();
        }

        return array_filter($counts);
    }

    public function removeOrphans(): void
    {
        DB::transaction(function (): void {
            $users = [];
            foreach (self::OWNED as $model) {
                $users = [...$users, ...$this->ids($this->ownerless($model)->distinct(), 'user_id')];
            }
            $this->deleteOwned(array_values(array_unique($users)));
        });
    }

    /**
     * @param  class-string<Model>  $model
     * @return Builder<covariant Model>
     */
    private function ownerless(string $model): Builder
    {
        return $model::query()->whereNotNull('user_id')->whereNotIn('user_id', User::query()->select('id'));
    }

    /**
     * @param  Builder<covariant Model>|Relation<covariant Model, covariant Model, mixed>  $query
     * @return list<int>
     */
    private function ids(Builder|Relation $query, string $column): array
    {
        return array_values($query->pluck($column)->map(fn (mixed $id): int => (int) $id)->all());
    }

    /** @param list<int> $users */
    private function deleteOwned(array $users): void
    {
        $services = $this->ids(Service::query()->whereIn('user_id', $users), 'id');
        $domains = $this->ids(Domain::query()->whereIn('user_id', $users), 'id');
        $this->mustNotMove($services);

        $invoices = $this->ids(Invoice::query()->whereIn('user_id', $users), 'id');
        Credit::query()->whereIn('user_id', $users)->delete();
        $this->deleteInvoices($invoices, $this->ids(Payment::query()->whereIn('invoice_id', $invoices), 'id'));
        Order::query()->whereIn('user_id', $users)->delete();
        // Orders of somebody who gave them this hosting.
        OrderItem::query()->whereIn('service_id', $services)->delete();
        DomainOrder::query()->whereIn('domain_id', $domains)->delete();
        Domain::query()->whereKey($domains)->delete();
        Service::query()->whereKey($services)->delete();
        // Moves of hosting that they gave to somebody else.
        ServiceTransfer::query()->whereIn('user_id', $users)->with('service')->get()
            ->each(fn (ServiceTransfer $transfer) => $transfer->update(['user_id' => $transfer->service->user_id]));
        Ticket::query()->whereIn('user_id', $users)->delete();
        ClientProfile::query()->whereIn('user_id', $users)->delete();
    }

    /**
     * @param  list<int>  $orders
     */
    private function invoicesOf(array $orders, bool $delete): void
    {
        /** @var Collection<int, Invoice> $invoices */
        $invoices = Invoice::query()->whereIn('order_id', $orders)
            ->when(! $delete, fn (Builder $query) => $query->where('status', InvoiceStatus::Unpaid))->get();
        foreach ($invoices as $invoice) {
            // Nobody should pay for what is not there. With a payment on it this is refused.
            $delete ? $this->invoice($invoice) : $this->payments->cancel($invoice);
        }
    }

    /**
     * @param  list<int>  $invoices
     * @param  list<int>  $payments  of these invoices
     */
    private function deleteInvoices(array $invoices, array $payments): void
    {
        Refund::query()->whereIn('payment_id', $payments)->delete();
        Credit::query()->whereIn('payment_id', $payments)->delete();
        Payment::query()->whereKey($payments)->delete();
        Invoice::query()->whereKey($invoices)->delete();
    }

    /** @param list<int> $services */
    private function mustNotMove(array $services): void
    {
        if (ServiceTransfer::query()->whereIn('service_id', $services)->tap(ServiceTransfer::open(...))->exists()) {
            throw new BillingException(__('This hosting is being moved to another server. Confirm or cancel that first.'));
        }
    }
}
