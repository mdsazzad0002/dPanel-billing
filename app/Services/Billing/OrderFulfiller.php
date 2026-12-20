<?php

namespace App\Services\Billing;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilDomainOrder;
use App\Jobs\FulfilOrderItem;
use App\Models\Domain;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Notifications\GiftReceived;
use App\Support\OrderWorker;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Call it in the transaction that marks the invoice as paid. */
class OrderFulfiller
{
    public function __construct(private readonly ServerPicker $servers) {}

    public function paid(Order $order): void
    {
        $order->update(['status' => OrderStatus::Paid]);
        // Two orders paid at the same moment must not choose the same email.
        $user = $order->gift_email === null ? User::query()->lockForUpdate()->findOrFail($order->customer_id ?? $order->user_id) : $this->receiver($order);

        foreach ($order->items as $item) {
            if ($item->kind === OrderItemKind::New && $item->service_id === null) {
                $service = new Service([
                    'plan_id' => $item->plan_id,
                    'server_id' => $item->server_id,
                    'external_id' => 'billing-'.Str::lower((string) Str::ulid()),
                    'plan_name' => $item->plan_name,
                    'package_slug' => $item->package_slug,
                    'os' => $item->options['os'] ?? null,
                    'hostname' => $item->options['hostname'] ?? null,
                    'cycle' => $item->cycle,
                    'currency' => $order->currency,
                    'amount' => $item->amount,
                    'resale_amount' => $item->resale_amount,
                    'status' => ServiceStatus::Pending,
                ]);
                $service->user_id = $user->id;
                $service->reseller_id = $order->customer_id === null ? null : $order->user_id;
                $service->save();
                if ($service->server_id !== null && ! $service->isVps()) {
                    $service->update(['panel_email' => $this->servers->panelEmail($service, $user, $service->server_id)]);
                }
                $item->update(['service_id' => $service->id]);
            }
            FulfilOrderItem::dispatch($item)->afterCommit();
        }

        foreach ($order->domainOrders as $item) {
            if ($item->action !== DomainAction::Renew && $item->domain_id === null) {
                $domain = new Domain([
                    'tld_id' => $item->tld_id,
                    'name' => $item->name,
                    'registrar' => $item->registrar,
                    'status' => DomainStatus::Pending,
                    'currency' => $order->currency,
                ]);
                $domain->user_id = $order->user_id;
                $domain->save();
                $item->update(['domain_id' => $domain->id]);
            }
            FulfilDomainOrder::dispatch($item)->afterCommit();
        }
        OrderWorker::afterResponse();
    }

    /** Who the hosting was bought for. An address without an account gets one now, and not before: anyone can type any address. */
    private function receiver(Order $order): User
    {
        $user = User::query()->firstOrCreate(['email' => $order->gift_email], ['name' => $order->gift_name]);
        if ($user->wasRecentlyCreated) {
            $user->forceFill(['referred_by' => $order->user_id])->save();
        }
        $user->notify(new GiftReceived($order->user->name, $order->items->pluck('plan_name')->join(', ', ' and '), $user->wasRecentlyCreated ? Password::broker()->createToken($user) : null));

        return User::query()->lockForUpdate()->findOrFail($user->id);
    }
}
