<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Enums\ServiceStatus;
use App\Support\Automation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A customer's hosting account on a dPanel server. Only
 * App\Services\Provisioning\ServiceManager changes its status.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $reseller_id who pays for it, when that is not the customer
 * @property int|null $plan_id
 * @property int|null $server_id
 * @property string $external_id
 * @property int|null $panel_user_id
 * @property string|null $panel_email when it is another one than the customer's own
 * @property int|null $vm_id the virtual machine on Proxmox, until it is deleted
 * @property string|null $os key of the template it was made from
 * @property string|null $hostname
 * @property string|null $root_password shown to the customer
 * @property string $plan_name
 * @property string $package_slug
 * @property BillingCycle $cycle
 * @property Currency $currency
 * @property int $amount what each cycle costs, without tax
 * @property int|null $resale_amount what the customer pays the reseller each cycle
 * @property ServiceStatus $status
 * @property string|null $suspend_reason
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $next_due_at
 * @property int|null $suspended_for_invoice_id suspended because this invoice was not paid
 * @property-read Invoice|null $suspendedFor
 * @property CarbonImmutable|null $delete_after
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read User|null $reseller
 * @property-read Server|null $server
 * @property-read IpAddress|null $ipAddress
 */
#[Fillable(['plan_id', 'server_id', 'external_id', 'panel_user_id', 'panel_email', 'vm_id', 'os', 'hostname', 'root_password', 'plan_name', 'package_slug', 'cycle', 'currency', 'amount', 'resale_amount', 'status', 'suspend_reason', 'suspended_for_invoice_id', 'activated_at', 'next_due_at', 'delete_after'])]
#[Hidden(['root_password'])]
class Service extends Model
{
    /** dPanel deletes once a day, so the email is free a little after `delete_after`. */
    public const PURGE_DAYS = 2;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'panel_user_id' => 'integer',
            'vm_id' => 'integer',
            'root_password' => 'encrypted',
            'cycle' => BillingCycle::class,
            'currency' => Currency::class,
            'amount' => 'integer',
            'resale_amount' => 'integer',
            'status' => ServiceStatus::class,
            'activated_at' => 'datetime',
            'next_due_at' => 'datetime',
            'delete_after' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    /** What this plan costs for the one who pays: a reseller pays less. */
    public function priceOf(Plan $plan): ?PlanPrice
    {
        $price = $plan->priceIn($this->currency, $this->cycle);

        return $this->reseller === null ? $price : $price?->forReseller($this->reseller);
    }

    /** A reseller may open again what they closed themselves, not what we or an unpaid invoice did. */
    public function isSuspendedBy(User $user): bool
    {
        return $this->status === ServiceStatus::Suspended && $this->suspended_for_invoice_id === null
            && $this->events()->where('action', 'suspended')->latest('id')->value('user_id') === $user->id;
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return HasOne<IpAddress, $this> */
    public function ipAddress(): HasOne
    {
        return $this->hasOne(IpAddress::class);
    }

    /** The email of its account on dPanel. Needs `user`. */
    public function panelEmail(): string
    {
        return $this->panel_email ?? $this->user->email;
    }

    public function isVps(): bool
    {
        return $this->server?->isProxmox() ?? false;
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<ServiceEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ServiceEvent::class);
    }

    /** @return HasMany<ServiceTransfer, $this> its moves to other servers */
    public function transfers(): HasMany
    {
        return $this->hasMany(ServiceTransfer::class);
    }

    /** @return BelongsTo<Invoice, $this> the unpaid invoice it is suspended for */
    public function suspendedFor(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'suspended_for_invoice_id');
    }

    /** Terminated, and dPanel still keeps the data. */
    public function canBeRestored(): bool
    {
        return $this->status === ServiceStatus::Suspended
            || ($this->status === ServiceStatus::Terminated && ($this->delete_after?->isFuture() ?? false));
    }

    /**
     * Something in it was paid for and did not work.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function needingAttention(Builder $query): void
    {
        $query->where('status', '!=', ServiceStatus::Terminated)->whereHas('orderItems', OrderItem::withProblem(...));
    }

    /**
     * Suspended so long for an unpaid invoice that the staff should decide to terminate it.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function toTerminate(Builder $query): void
    {
        $query->where('status', ServiceStatus::Suspended)->whereHas('suspendedFor', fn (Builder $query) => $query
            ->where('status', InvoiceStatus::Unpaid)->where('due_at', '<=', now()->subDays(Automation::terminateDays())));
    }

    /**
     * On its server without an order: it was made on the panel and taken over.
     *
     * @return Builder<self>
     */
    public static function withoutOrder(): Builder
    {
        return self::query()->where(self::onServer(...))->whereDoesntHave('orderItems', fn (Builder $query) => $query->where('kind', OrderItemKind::New));
    }

    /**
     * Still has an account (and so its email) on its server.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function onServer(Builder $query): void
    {
        $query->where('status', '!=', ServiceStatus::Terminated)->orWhere('delete_after', '>', now()->subDays(self::PURGE_DAYS));
    }
}
