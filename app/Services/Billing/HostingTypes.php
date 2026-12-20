<?php

namespace App\Services\Billing;

use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\PlanCategory;
use App\Enums\ServiceStatus;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Service;
use App\Models\User;
use App\Support\Selling;
use Illuminate\Database\Eloquent\Builder;

/** One package of each type for each person: who wants more upgrades it. */
class HostingTypes
{
    /**
     * What somebody has, or will have when an order is paid.
     *
     * @param  string|null  $email  of who has no account yet, or may have one
     * @return list<PlanCategory>
     */
    public function heldBy(?User $user, ?string $email = null): array
    {
        $email ??= $user?->email;
        $services = $user === null ? [] : Service::query()->where('user_id', $user->id)->where('status', '!=', ServiceStatus::Terminated)->whereNotNull('plan_id')->pluck('plan_id')->all();
        $ordered = OrderItem::query()->where('kind', OrderItemKind::New)->whereNull('service_id')
            ->whereHas('order', fn (Builder $query) => $query->where('status', '!=', OrderStatus::Cancelled)->where(fn (Builder $query) => $query
                ->where('gift_email', $email)
                ->when($user, fn (Builder $query, User $user) => $query->orWhere('customer_id', $user->id)
                    ->orWhere(fn (Builder $query) => $query->whereNull('customer_id')->whereNull('gift_email')->where('user_id', $user->id)))))
            ->pluck('plan_id')->all();

        return array_values(Plan::query()->whereKey(array_unique([...$services, ...$ordered]))->get()
            ->map(fn (Plan $plan) => $plan->category)->unique()->all());
    }

    /**
     * For a word about it before somebody fills in the whole form.
     *
     * @param  list<Plan>  $plans
     */
    public function heldIn(array $plans, User $user): ?string
    {
        $held = Selling::onePerType() ? $this->heldBy($user) : [];

        return array_find($plans, fn (Plan $plan) => in_array($plan->category, $held, true))?->category->label();
    }

    /**
     * @param  list<Plan>  $plans  in one order
     * @param  User|null  $owner  who gets them; null when they have no account yet
     * @param  string|null  $forName  when it is not for who orders
     */
    public function mustBeFree(array $plans, ?User $owner, ?string $email = null, ?string $forName = null): void
    {
        if (! Selling::onePerType()) {
            return;
        }
        $held = $this->heldBy($owner, $email);
        $seen = [];
        foreach ($plans as $plan) {
            $type = ['type' => $plan->category->label()];
            if (in_array($plan->category, $seen, true)) {
                throw new BillingException(__('One person can have one package of :type. Choose the biggest one, or buy the other for someone else in an order of its own.', $type));
            }
            if (in_array($plan->category, $held, true)) {
                throw new BillingException($forName === null
                    ? __('You already have :type, or an order for it that is not paid. Upgrade it, or pay or cancel that order. You can also buy this for someone else.', $type)
                    : __(':name already has :type, or an order for it that is not paid.', [...$type, 'name' => $forName]));
            }
            $seen[] = $plan->category;
        }
    }
}
