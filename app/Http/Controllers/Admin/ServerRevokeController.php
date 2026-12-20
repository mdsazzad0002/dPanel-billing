<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsServices;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use App\Services\Provisioning\ServiceMover;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Takes a server out of use: no new orders, its hosting to other servers, then its credentials are deleted. */
class ServerRevokeController extends Controller
{
    use PresentsServices;

    public function __construct(private readonly ServiceMover $mover) {}

    public function show(Server $server): Response
    {
        $services = $server->services()->where('status', '!=', ServiceStatus::Terminated)
            ->with(['user', 'transfers' => fn ($query) => $query->tap(ServiceTransfer::open(...))])->orderBy('id')->get();

        return Inertia::render('admin/servers/Revoke', [
            'server' => [...$server->only(['id', 'name', 'is_active']), 'type' => $server->type->value],
            'services' => $services->map(fn (Service $service) => [
                ...$this->serviceRow($service),
                'customer' => $service->user->only(['name', 'email']),
                'transfer' => $service->transfers->first()?->status->value,
            ]),
            'movable' => $services->filter($this->isMovable(...))->count(),
            'targets' => $this->mover->targets($server)->map->only(['id', 'name'])->values(),
            'open_orders' => OrderItem::holdingPlace()->where('server_id', $server->id)->whereNull('service_id')->count(),
            'arriving' => ServiceTransfer::query()->tap(ServiceTransfer::open(...))->where('to_server_id', $server->id)->count(),
            'closed' => $server->closedAccounts(),
            'can_remove' => ! $server->isInUse(),
        ]);
    }

    /** No new orders from now on. */
    public function store(Server $server): RedirectResponse
    {
        $server->update(['is_active' => false]);

        return $this->done($server, __('This server gets no new orders any more.'));
    }

    public function move(Request $request, Server $server): RedirectResponse
    {
        $data = $request->validate(['server_id' => ['required', 'integer', 'exists:servers,id']]);
        $to = Server::query()->findOrFail((int) $data['server_id']);
        if ($server->is_active) {
            throw ValidationException::withMessages(['server_id' => __('Stop new orders on this server first.')]);
        }
        try {
            $this->mover->check($server, $to);
        } catch (BillingException|ProvisioningException $e) {
            throw ValidationException::withMessages(['server_id' => $e->getMessage()]);
        }

        $started = 0;
        $problems = [];
        foreach ($server->services()->where('status', ServiceStatus::Active)->with(['user', 'transfers'])->orderBy('id')->get()->filter($this->isMovable(...)) as $service) {
            try {
                $this->mover->start($service, $to, $request->user());
                $started++;
            } catch (BillingException|ProvisioningException $e) {
                $problems[] = "{$service->plan_name}, {$service->user->email}: {$e->getMessage()}";
            }
        }
        // The others go on.
        Inertia::flash('problems', $problems);

        return $this->done($server, trans_choice('{0} No hosting could be moved.|{1} :count hosting account is being copied.|[2,*] :count hosting accounts are being copied.', $started), $problems === [] && $started > 0 ? 'success' : 'warning');
    }

    /**
     * Removes a server that is gone or was added by mistake, with everything on
     * it. Nothing is asked of the server. Stops at the first problem; what is
     * closed by then stays closed, and trying again goes on from there.
     */
    public function destroy(Request $request, Server $server, ServiceManager $services, PaymentRecorder $payments): RedirectResponse
    {
        $request->validate(
            ['confirm_name' => ['required', 'string', Rule::in([$server->name])]],
            ['confirm_name.in' => __('This is not the name of the server.')],
        );
        $moves = ServiceTransfer::query()->tap(ServiceTransfer::open(...))
            ->where(fn (Builder $query) => $query->where('from_server_id', $server->id)->orWhere('to_server_id', $server->id));
        if ($moves->exists()) {
            throw ValidationException::withMessages(['confirm_name' => __('Hosting is being moved from or to this server. Confirm or cancel that first.')]);
        }

        // Nobody can order on it while this runs.
        $server->update(['is_active' => false]);
        try {
            $orders = OrderItem::holdingPlace()->where('server_id', $server->id)->whereNull('service_id')->pluck('order_id');
            foreach (Invoice::query()->whereIn('order_id', $orders)->get() as $invoice) {
                $this->cancelOrder($payments, $invoice);
            }
            foreach ($server->services()->where('status', '!=', ServiceStatus::Terminated)->orderBy('id')->get() as $service) {
                $services->forget($service, $request->user(), "The server {$server->name} was removed.");
            }
        } catch (BillingException|ProvisioningException $e) {
            throw ValidationException::withMessages(['confirm_name' => $e->getMessage()]);
        }
        // An order can have been paid in the meantime.
        if ($server->isInUse()) {
            throw ValidationException::withMessages(['confirm_name' => __('Something changed on this server in the meantime. Look at it and try again.')]);
        }

        $server->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Server removed. Nothing was changed on the server itself.')]);

        return to_route('admin.servers.index');
    }

    private function cancelOrder(PaymentRecorder $payments, Invoice $invoice): void
    {
        try {
            $payments->cancel($invoice);
        } catch (BillingException $e) {
            throw new BillingException("{$invoice->number}: {$e->getMessage()}", previous: $e);
        }
    }

    private function isMovable(Service $service): bool
    {
        return $service->status === ServiceStatus::Active && ! $service->isVps()
            && ! $service->transfers->contains(fn (ServiceTransfer $transfer) => $transfer->isOpen());
    }

    private function done(Server $server, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.servers.revoke.show', $server);
    }
}
