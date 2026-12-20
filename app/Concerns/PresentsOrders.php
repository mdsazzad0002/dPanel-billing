<?php

namespace App\Concerns;

use App\Enums\OrderItemKind;
use App\Enums\OrderStage;
use App\Models\DomainOrder;
use App\Models\Order;
use App\Models\OrderItem;

/** Load the items, the domain orders and the invoice first. */
trait PresentsOrders
{
    /** @return array<string, mixed> */
    protected function orderRow(Order $order, bool $forStaff = false): array
    {
        $stage = $order->stage();

        return [
            ...$order->only(['id', 'currency', 'total']),
            // A customer cannot do anything about a problem of ours: we are still busy with it.
            'stage' => $stage === OrderStage::Problem && ! $forStaff ? OrderStage::Working : $stage,
            'created_at' => $order->created_at->toIso8601String(),
            'titles' => array_column($this->orderItems($order), 'title'),
            'invoice_id' => $order->invoice?->id,
        ];
    }

    /** @return list<array<string, mixed>> what was ordered; `type` is service or domain, and `target_id` what came of it */
    protected function orderItems(Order $order, bool $forStaff = false): array
    {
        $hosting = $order->items->toBase()->map(fn (OrderItem $item) => [
            'key' => "service-{$item->id}",
            'type' => 'service',
            'title' => $item->plan_name,
            'what' => match ($item->kind) {
                OrderItemKind::New => $order->gift_name === null ? __('New hosting') : __('Hosting for :name', ['name' => $order->gift_name]),
                OrderItemKind::Upgrade => __('Change of plan'),
                OrderItemKind::Renewal => __('Renewal'),
            },
            'amount' => $item->amount + $item->setup_fee,
            // A gift is of the other person: the buyer cannot open it.
            'target_id' => $order->gift_email !== null && ! $forStaff ? null : $item->service_id,
            'is_gift' => $order->gift_email !== null,
            // Hosting that a reseller bought for a customer has its page in their panel.
            'is_resold' => $order->customer_id !== null,
            'is_done' => $item->fulfilled_at !== null,
            'done_at' => $item->fulfilled_at?->toIso8601String(),
            'error' => $forStaff && $item->fulfilled_at === null ? $item->error : null,
        ]);
        $domains = $order->domainOrders->toBase()->map(fn (DomainOrder $item) => [
            'key' => "domain-{$item->id}",
            'type' => 'domain',
            'title' => $item->name,
            'what' => __('Domain').', '.mb_strtolower($item->action->label()).', '.trans_choice(':count year|:count years', $item->years),
            'amount' => $item->amount,
            'target_id' => $item->domain_id,
            'is_gift' => false,
            'is_resold' => false,
            'is_done' => $item->fulfilled_at !== null,
            'done_at' => $item->fulfilled_at?->toIso8601String(),
            'error' => $forStaff && $item->fulfilled_at === null ? $item->error : null,
        ]);

        return [...$hosting->values()->all(), ...$domains->values()->all()];
    }
}
