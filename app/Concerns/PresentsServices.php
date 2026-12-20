<?php

namespace App\Concerns;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Services\Provisioning\DpanelClient;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\UsageHistory;
use Inertia\DeferProp;
use Inertia\Inertia;

trait PresentsServices
{
    /** @return array<string, mixed> `ServiceRow` in resources/js/types/service.ts */
    protected function serviceRow(Service $service): array
    {
        return [
            ...$service->only(['id', 'plan_name', 'status', 'cycle', 'currency', 'amount']),
            'next_due_at' => $service->next_due_at?->toIso8601String(),
            'created_at' => $service->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> `CustomerServiceRow`; needs `server` */
    protected function customerServiceRow(Service $service): array
    {
        return [
            ...$this->serviceRow($service),
            // What the reseller pays us is between them and us.
            ...($service->reseller === null ? ['sold_by' => null] : ['sold_by' => $service->reseller->tradeName(), 'amount' => $service->resale_amount]),
            // That the staff have something to fix is not the customer's problem.
            'status' => $service->status === ServiceStatus::Failed ? ServiceStatus::Pending : $service->status,
            'has_panel' => $service->status === ServiceStatus::Active && $service->server !== null && ! $service->isVps(),
        ];
    }

    /** @return array<string, mixed> `SoldServiceRow`, for the reseller; needs `user` */
    protected function soldServiceRow(Service $service): array
    {
        return [
            ...$this->serviceRow($service),
            'status' => $service->status === ServiceStatus::Failed ? ServiceStatus::Pending : $service->status,
            'resale_amount' => $service->resale_amount,
            'customer' => $service->user->only(['id', 'name', 'email']),
        ];
    }

    /**
     * What the account uses now, asked from dPanel after the page is shown.
     * Null when there is nothing to ask.
     */
    protected function usageOf(Service $service): ?DeferProp
    {
        $server = $service->server;
        if ($server === null || $server->isProxmox() || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            return null;
        }

        return Inertia::defer(function () use ($server, $service): array {
            $history = app(UsageHistory::class);
            try {
                $account = (new DpanelClient($server))->usage([$service->external_id])[$service->external_id] ?? null;
                if ($account !== null) {
                    $history->remember($service, $account);
                }
            } catch (ProvisioningException) {
                // The server page and the monitor report a server that is down.
                $account = null;
            }

            return ['account' => $account, 'history' => $history->of($service)];
        });
    }
}
