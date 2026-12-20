<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\OrderStage;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $customer_id ordered by a reseller for this customer
 * @property int|null $coupon_id
 * @property string|null $coupon_code
 * @property OrderStatus $status
 * @property Currency $currency
 * @property int $total
 * @property CarbonImmutable $created_at
 * @property string|null $gift_name bought for this person, who gets the hosting
 * @property string|null $gift_email
 * @property-read User $user
 * @property-read User|null $customer
 * @property-read Invoice|null $invoice
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, DomainOrder> $domainOrders
 */
#[Fillable(['gift_name', 'gift_email', 'customer_id', 'coupon_id', 'coupon_code', 'status', 'currency', 'total'])]
class Order extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'currency' => Currency::class, 'total' => 'integer'];
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<DomainOrder, $this> */
    public function domainOrders(): HasMany
    {
        return $this->hasMany(DomainOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** The same as atStage(), for an order that is loaded. */
    public function stage(): OrderStage
    {
        if ($this->status !== OrderStatus::Paid) {
            return $this->status === OrderStatus::Pending ? OrderStage::Unpaid : OrderStage::Cancelled;
        }
        $open = $this->items->toBase()->concat($this->domainOrders)->whereNull('fulfilled_at');

        return match (true) {
            $open->isEmpty() => OrderStage::Done,
            $open->whereNotNull('error')->isNotEmpty() => OrderStage::Problem,
            default => OrderStage::Working,
        };
    }

    /** @param Builder<covariant self> $query */
    public static function atStage(Builder $query, OrderStage ...$stages): void
    {
        $open = fn (Builder $query) => $query->whereNull('fulfilled_at');
        $stuck = fn (Builder $query) => $query->whereNull('fulfilled_at')->whereNotNull('error');
        $either = fn (\Closure $which) => fn (Builder $query) => $query->whereHas('items', $which)->orWhereHas('domainOrders', $which);

        foreach ($stages as $stage) {
            $query->orWhere(fn (Builder $query) => match ($stage) {
                OrderStage::Unpaid => $query->where('status', OrderStatus::Pending),
                OrderStage::Cancelled => $query->where('status', OrderStatus::Cancelled),
                OrderStage::Done => $query->where('status', OrderStatus::Paid)->whereNot($either($open)),
                OrderStage::Problem => $query->where('status', OrderStatus::Paid)->where($either($stuck)),
                OrderStage::Working => $query->where('status', OrderStatus::Paid)->where($either($open))->whereNot($either($stuck)),
            });
        }
    }

    /**
     * Its number, what is in it, or the number of its invoice.
     *
     * @template TQuery of Builder<covariant self>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function matching(Builder $query, string $search, string $like): Builder
    {
        $number = ltrim($search, '#');

        return $query->when(ctype_digit($number), fn (Builder $query) => $query->whereKey((int) $number))
            ->orWhereHas('items', fn (Builder $query) => $query->where('plan_name', 'like', $like))
            ->orWhereHas('domainOrders', fn (Builder $query) => $query->where('name', 'like', $like))
            ->orWhereHas('invoice', fn (Builder $query) => $query->where('number', 'like', $like));
    }
}
