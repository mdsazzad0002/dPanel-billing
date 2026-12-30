<?php

namespace App\Services\Provisioning;

use App\Enums\OrderItemKind;
use App\Enums\ServiceStatus;
use App\Models\IpAddress;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Services\Billing\BillingException;
use Illuminate\Support\Facades\DB;

/**
 * Makes our record of a service say what is true: the staff moved it by hand,
 * or something in it was wrong. Nothing on the old server changes, and nobody
 * gets an email.
 *
 * @phpstan-import-type Inventory from PanelSync
 */
class ServiceCorrector
{
    private const NOTED = ['external_id', 'panel_user_id', 'vm_id', 'package_slug', 'amount', 'status', 'next_due_at'];

    public function __construct(private readonly ServiceManager $services, private readonly PanelSync $panel) {}

    /**
     * @param  array<string, mixed>  $values  columns of the service
     * @param  string|null  $address  of a virtual server, from the pool of its server
     */
    public function correct(Service $service, array $values, bool $connect, User $staff, ?string $address = null): void
    {
        $this->services->exclusively($service, function (Service $service) use ($values, $connect, $staff, $address): void {
            $this->mustNotMove($service);
            $from = $service->server;
            $to = Server::query()->findOrFail((int) ($values['server_id'] ?? $service->server_id));
            $this->mustFit($service, $to);
            $service->fill($this->withDates($service, $values));
            if ($connect && ! $to->isProxmox()) {
                $service->fill(['panel_user_id' => $this->connect($service, $to, $this->panel->inventory($to))]);
            }
            $this->save($service, $from, $to, $staff, $address);
        });
    }

    /**
     * All hosting of a server that was moved by hand. One that cannot be
     * connected stays where it is and does not stop the others.
     *
     * @return array{done: int, problems: list<string>}
     */
    public function moveAll(Server $from, Server $to, bool $connect, User $staff): array
    {
        if ($from->is($to) || $from->type !== $to->type) {
            throw new BillingException(__('Choose another server of the same type.'));
        }
        $inventory = $connect && ! $to->isProxmox() ? $this->panel->inventory($to) : null;
        $done = 0;
        $problems = [];
        foreach ($from->services()->where('status', '!=', ServiceStatus::Terminated)->with('user')->orderBy('id')->get() as $service) {
            try {
                $this->services->exclusively($service, function (Service $service) use ($from, $to, $inventory, $staff): void {
                    $this->mustNotMove($service);
                    // Known only when the account there was found.
                    $service->panel_user_id = $inventory === null ? null : $this->connect($service, $to, $inventory);
                    $service->server_id = $to->id;
                    $this->save($service, $from, $to, $staff);
                });
                $done++;
            } catch (BillingException|ProvisioningException $e) {
                $problems[] = "{$service->plan_name}, {$service->user->email}: {$e->getMessage()}";
            }
        }
        // Orders that have no account yet get it on the new server.
        OrderItem::holdingPlace()->where('server_id', $from->id)->whereNull('service_id')->update(['server_id' => $to->id]);

        return ['done' => $done, 'problems' => $problems];
    }

    /**
     * Finds the account of this customer on the panel and gives it our ID, so
     * that logging in, suspending and the rest work there.
     *
     * @param  Inventory  $inventory
     */
    private function connect(Service $service, Server $to, array $inventory): int
    {
        // Somebody with more hosting there has more than one account.
        $taken = $to->services()->whereKeyNot($service->id)->whereNotNull('panel_user_id')->pluck('panel_user_id')->all();
        $accounts = $inventory['accounts']->where('status', '!=', 'closed')->whereNotIn('user_id', $taken);
        $account = $accounts->firstWhere('external_id', $service->external_id)
            ?? $accounts->first(fn (array $account) => $service->user->email !== '' && strcasecmp($account['email'], $service->user->email) === 0)
            ?? throw new BillingException(__('There is no account with the email :email on :server. Make it there first, or save without connecting.', ['email' => $service->user->email, 'server' => $to->name]));
        if ($account['external_id'] !== null && $account['external_id'] !== $service->external_id && Service::query()->where('external_id', $account['external_id'])->exists()) {
            throw new BillingException(__('The account of :email on :server belongs to other hosting in billing.', ['email' => $account['email'], 'server' => $to->name]));
        }
        (new DpanelClient($to))->adopt($account['user_id'], $account['email'], $service->external_id, $service->package_slug);

        return $account['user_id'];
    }

    private function save(Service $service, ?Server $from, Server $to, User $staff, ?string $address = null): void
    {
        DB::transaction(function () use ($service, $from, $to, $staff, $address): void {
            $notes = [];
            if ($from?->id !== $to->id) {
                $notes[] = ($from->name ?? 'No server')." to {$to->name}";
            }
            foreach (self::NOTED as $field) {
                if ($service->isDirty($field)) {
                    $notes[] = "{$field}: ".($service->getRawOriginal($field) ?? '–').' to '.($service->getAttributes()[$field] ?? '–');
                }
            }
            $service->save();
            $service->setRelation('server', $to);
            // This is what holds the place on a server.
            $service->orderItems()->where('kind', OrderItemKind::New)->update(['server_id' => $to->id]);
            IpAddress::query()->where('service_id', $service->id)->where('server_id', '!=', $to->id)->update(['service_id' => null]);
            if ($address !== null && $address !== $service->ipAddress()->value('address')) {
                $this->giveAddress($service, $to, $address);
                $notes[] = "IP address {$address}";
            }
            if ($notes !== []) {
                $service->events()->create(['user_id' => $staff->id, 'action' => 'corrected', 'note' => mb_substr(implode(', ', $notes), 0, 500)]);
            }
        });
    }

    private function giveAddress(Service $service, Server $server, string $address): void
    {
        $new = $server->ipAddresses()->where('address', $address)->lockForUpdate()->first();
        if ($new === null || ($new->service_id !== null && $new->service_id !== $service->id)) {
            throw new BillingException(__(':address is not a free address of :server.', ['address' => $address, 'server' => $server->name]));
        }
        IpAddress::query()->where('service_id', $service->id)->whereKeyNot($new->id)->update(['service_id' => null]);
        $new->forceFill(['service_id' => $service->id])->save();
    }

    /**
     * What goes with a status.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function withDates(Service $service, array $values): array
    {
        $status = $values['status'] ?? $service->status;
        if ($status === $service->status) {
            return $values;
        }

        return $values + match ($status) {
            ServiceStatus::Active => ['activated_at' => $service->activated_at ?? now(), 'suspend_reason' => null, 'suspended_for_invoice_id' => null, 'delete_after' => null],
            ServiceStatus::Suspended => ['activated_at' => $service->activated_at ?? now(), 'delete_after' => null],
            default => [],
        };
    }

    private function mustFit(Service $service, Server $to): void
    {
        if ($service->server !== null && $service->server->type !== $to->type) {
            throw new BillingException(__('Choose another server of the same type.'));
        }
    }

    private function mustNotMove(Service $service): void
    {
        if ($service->transfers()->tap(ServiceTransfer::open(...))->exists()) {
            throw new BillingException(__('This hosting is being moved to another server. Confirm or cancel that first.'));
        }
    }
}
