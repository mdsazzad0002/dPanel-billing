<?php

namespace App\Services\Billing;

use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServerStatus;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds the server for a new order before anyone pays. dPanel allows one
 * account per email on a server, so more hosting of one customer goes to
 * another server, or gets an email of its own there.
 * A Proxmox server needs a free address in its pool for every new VPS.
 */
class ServerPicker
{
    /** Unpaid orders keep their place on a server, so nobody can take them all. */
    private const MOST_UNPAID = 10;

    /**
     * Call it in a transaction: the rows stay locked until the order is saved.
     *
     * @param  User  $user  who orders
     * @param  User|null  $customer  who gets it, when that is somebody else
     */
    public function pick(Plan $plan, User $user, ?User $customer = null): Server
    {
        // Two orders at the same moment wait for each other.
        User::query()->whereKey($user->id)->lockForUpdate()->first();
        $unpaid = OrderItem::query()->where('kind', OrderItemKind::New)
            ->whereHas('order', fn (Builder $query) => $query->where('user_id', $user->id)->where('status', OrderStatus::Pending))->count();
        if ($unpaid >= self::MOST_UNPAID) {
            throw new BillingException(__('You have many orders that are not paid yet. Pay or cancel them first.'));
        }
        $servers = $plan->servers()->where('is_active', true)->where('status', '!=', ServerStatus::Down)
            ->whereHas('packages', fn (Builder $query) => $query->where('slug', $plan->package_slug))
            ->orderBy('servers.id')->lockForUpdate()->get();

        $accounts = $this->accounts($servers);
        $own = $this->serversOf($customer ?? $user);

        $withRoom = $servers->filter(fn (Server $server) => ($server->max_accounts === null || $accounts[$server->id] < $server->max_accounts)
            && (! $server->isProxmox() || $this->freeAddresses($server) > 0));

        // Rather a server where the customer has no account yet: there they can use their own email.
        return $withRoom->sortBy([
            fn (Server $a, Server $b) => (! $a->isProxmox() && $own->contains($a->id)) <=> (! $b->isProxmox() && $own->contains($b->id)),
            fn (Server $a, Server $b) => $accounts[$a->id] <=> $accounts[$b->id],
        ])->first() ?? throw new BillingException(__('This plan is sold out right now. Please try again later.'));
    }

    /**
     * The email for the account of this hosting on a server: the customer's
     * own, or when they have an account with it there already, one that comes
     * in the same mailbox (`name+h12@example.com`). Null for their own.
     */
    public function panelEmail(Service $service, User $user, int $serverId): ?string
    {
        $isTaken = Service::query()->whereKeyNot($service->id)->where('user_id', $user->id)->where('server_id', $serverId)->whereNull('panel_email')->where(Service::onServer(...))->exists()
            || ServiceTransfer::holdingPlace()->where('service_id', '!=', $service->id)->where('user_id', $user->id)->where('extra_server_id', $serverId)
                ->whereHas('service', fn (Builder $query) => $query->whereNull('panel_email'))->exists();

        return $isTaken ? Str::beforeLast($user->email, '@')."+h{$service->id}@".Str::afterLast($user->email, '@') : null;
    }

    /**
     * Where the customer has an account, or an order that will make one. Also
     * the second account of hosting that moves, until dPanel has deleted it.
     *
     * @return Collection<int, int> server IDs
     */
    public function serversOf(User $user, ?Service $except = null): Collection
    {
        $orders = OrderItem::holdingPlace()->where(fn (Builder $query) => $query
            ->whereHas('service', fn (Builder $query) => $query->where('user_id', $user->id))
            // Hosting can belong to somebody else than who ordered it.
            ->orWhere(fn (Builder $query) => $query->whereNull('service_id')->whereHas('order', fn (Builder $query) => $query
                ->where('customer_id', $user->id)->orWhere(fn (Builder $query) => $query->whereNull('customer_id')->whereNull('gift_email')->where('user_id', $user->id)))))
            ->when($except, fn (Builder $query, Service $service) => $query->where(fn (Builder $query) => $query->whereNull('service_id')->orWhere('service_id', '!=', $service->id)));
        $extra = ServiceTransfer::holdingPlace()->where('user_id', $user->id)
            ->when($except, fn (Builder $query, Service $service) => $query->where('service_id', '!=', $service->id));

        $imported = Service::withoutOrder()->where('user_id', $user->id)
            ->when($except, fn (Builder $query, Service $service) => $query->whereKeyNot($service->id));

        return $orders->pluck('server_id')->merge($extra->pluck('extra_server_id'))->merge($imported->pluck('server_id'))->filter()->unique()->values();
    }

    public function hasRoom(Server $server): bool
    {
        return $server->max_accounts === null || $this->accounts(new EloquentCollection([$server]))[$server->id] < $server->max_accounts;
    }

    /**
     * @param  EloquentCollection<int, Server>  $servers
     * @return array<int, int> how many accounts there are, or will be, by server ID
     */
    private function accounts(EloquentCollection $servers): array
    {
        $ids = $servers->modelKeys();
        $orders = OrderItem::holdingPlace()->whereIn('server_id', $ids)->selectRaw('server_id, count(*) as total')->groupBy('server_id')->pluck('total', 'server_id');
        $extra = ServiceTransfer::holdingPlace()->whereIn('extra_server_id', $ids)->selectRaw('extra_server_id, count(*) as total')->groupBy('extra_server_id')->pluck('total', 'extra_server_id');

        $imported = Service::withoutOrder()->whereIn('server_id', $ids)->selectRaw('server_id, count(*) as total')->groupBy('server_id')->pluck('total', 'server_id');

        return $servers->mapWithKeys(fn (Server $server) => [$server->id => (int) $orders->get($server->id, 0) + (int) $extra->get($server->id, 0) + (int) $imported->get($server->id, 0)])->all();
    }

    /** Addresses not taken, and not promised to an order that has no VPS yet. */
    private function freeAddresses(Server $server): int
    {
        $free = $server->ipAddresses()->whereNull('service_id')->count();
        $waiting = OrderItem::holdingPlace()->where('server_id', $server->id)
            ->where(fn (Builder $query) => $query->whereNull('service_id')->orWhereDoesntHave('service.ipAddress'))->count();

        return $free - $waiting;
    }
}
