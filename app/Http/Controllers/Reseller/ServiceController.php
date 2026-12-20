<?php

namespace App\Http\Controllers\Reseller;

use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
use App\Concerns\ReadsListQuery;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Service;
use App\Services\Billing\BillingException;
use App\Services\Billing\ServiceUpgrader;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** Hosting that a reseller pays for; any other is a 404. */
class ServiceController extends Controller
{
    use PresentsInvoices, PresentsServices, ReadsListQuery;

    private const FILTERS = [
        'active' => [ServiceStatus::Active],
        'pending' => [ServiceStatus::Pending, ServiceStatus::Failed],
        'suspended' => [ServiceStatus::Suspended],
        'terminated' => [ServiceStatus::Terminated],
    ];

    public function __construct(private readonly ServiceManager $manager) {}

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, array_keys(self::FILTERS), ['plan_name', 'next_due_at']);
        $counts = $request->user()->soldServices()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('reseller/services/Index', [
            'services' => Service::query()->where('reseller_id', $request->user()->id)->with('user')
                ->when(self::FILTERS[$list['filter']] ?? null, fn (Builder $query, array $statuses) => $query->whereIn('status', $statuses))
                ->tap(fn (Builder $query) => $this->searchWithCustomer($query, ['plan_name'], $list['search']))
                ->tap(fn ($query) => $this->sortList($query, $list))
                ->paginate(20)->withQueryString()->through($this->soldServiceRow(...)),
            'list' => $list,
            'counts' => ['' => (int) $counts->sum(), ...array_map(fn (array $statuses) => (int) $counts->only(array_column($statuses, 'value'))->sum(), self::FILTERS)],
        ]);
    }

    public function show(Request $request, int $service, ServiceUpgrader $upgrader): Response
    {
        $service = $this->own($request, $service);
        $unpaid = array_filter([$this->manager->openRenewal($service), $this->manager->openUpgrade($service)]);

        return Inertia::render('reseller/services/Show', [
            'service' => [
                ...$this->soldServiceRow($service),
                'panel_email' => $service->panelEmail(),
                'suspend_reason' => $service->status === ServiceStatus::Suspended ? $service->suspend_reason : null,
                'delete_after' => $service->status === ServiceStatus::Terminated ? $service->delete_after?->toIso8601String() : null,
                'resale_input' => $service->resale_amount === null ? '' : Money::toDecimal($service->resale_amount),
            ],
            'can' => [
                'login' => $service->status === ServiceStatus::Active && ! $service->isVps(),
                'suspend' => $service->status === ServiceStatus::Active,
                'restore' => $service->isSuspendedBy($request->user()),
                'terminate' => in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true),
            ],
            'usage' => $this->usageOf($service),
            'unpaid' => $request->user()->invoices()->where('status', InvoiceStatus::Unpaid)
                ->whereIn('order_id', array_map(fn (OrderItem $item) => $item->order_id, array_values($unpaid)))->get()->map($this->invoiceRow(...)),
            'upgrades' => $upgrader->options($service)->map(fn (array $option) => [
                ...$option['plan']->only(['id', 'name']), 'amount' => $option['price']->amount, 'total' => $option['quote']->total,
            ]),
            'invoices' => $request->user()->invoices()->whereIn('order_id', $service->orderItems()->select('order_id'))->latest('id')->get()->map($this->invoiceRow(...)),
        ]);
    }

    public function login(Request $request, int $service): BaseResponse
    {
        $service = $this->own($request, $service);
        $url = '';
        $this->attempt(function () use ($service, &$url): void {
            $url = $this->manager->loginUrl($service);
        });

        return Inertia::location($url);
    }

    /** What their customer pays them; also what the customer sees. */
    public function price(Request $request, int $service): RedirectResponse
    {
        $service = $this->own($request, $service);
        $data = $request->validate(['resale' => ['nullable', 'string', 'regex:'.$service->currency->pattern()]], attributes: ['resale' => __('selling price')]);
        $service->update(['resale_amount' => isset($data['resale']) ? Money::toMinor($data['resale']) : null]);

        return $this->done($service, __('Selling price saved.'));
    }

    public function upgrade(Request $request, int $service, ServiceUpgrader $upgrader): RedirectResponse
    {
        $service = $this->own($request, $service);
        $data = $request->validate(['plan' => ['required', 'integer'], 'total' => ['required', 'integer', 'min:0']]);
        try {
            $plan = Plan::query()->whereKey($data['plan'])->first() ?? throw new BillingException(__('This upgrade is not possible now.'));
            $invoice = $upgrader->order($service, $plan, (int) $data['total']);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        }

        return to_route('invoices.show', $invoice);
    }

    public function suspend(Request $request, int $service): RedirectResponse
    {
        $service = $this->own($request, $service);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->attempt(fn () => $this->manager->suspend($service, $request->user(), $data['reason'] ?? null));

        return $this->done($service, __('Hosting suspended.'));
    }

    public function restore(Request $request, int $service): RedirectResponse
    {
        $service = $this->own($request, $service);
        if (! $service->isSuspendedBy($request->user())) {
            throw ValidationException::withMessages(['service' => __('You can only open hosting that you suspended yourself. Pay its invoice, or contact us.')]);
        }
        $this->attempt(fn () => $this->manager->restore($service, $request->user()));

        return $this->done($service, __('Hosting opened again.'));
    }

    /** Ends the renewals too. Only we can bring it back, while dPanel keeps the data. */
    public function terminate(Request $request, int $service): RedirectResponse
    {
        $service = $this->own($request, $service);
        $request->validate(['confirm' => ['accepted']]);
        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw ValidationException::withMessages(['service' => __('This hosting cannot be closed now.')]);
        }
        $this->attempt(fn () => $this->manager->terminate($service, $request->user(), null));

        return $this->done($service, __('Hosting closed.'));
    }

    private function own(Request $request, int $service): Service
    {
        return $request->user()->soldServices()->with(['user', 'server'])->findOrFail($service);
    }

    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        } catch (ProvisioningException $e) {
            report($e);
            throw ValidationException::withMessages(['service' => __('The server does not answer right now. Try again in a minute.')]);
        }
    }

    private function done(Service $service, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('reseller.services.show', $service->id);
    }
}
