<?php

namespace App\Http\Middleware;

use App\Enums\InvoiceStatus;
use App\Enums\PlanCategory;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Chat;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\Domains\RegistrarManager;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGateway;
use App\Services\Support\ChatDesk;
use App\Support\AiSettings;
use App\Support\Branding;
use App\Support\Currencies;
use App\Support\Impersonation;
use App\Support\LoginSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Middleware;
use Laravel\Fortify\Features;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => Setting::read('company_name', (string) config('app.name')),
            'tagline' => Setting::read('tagline'),
            'support' => [
                'email' => Setting::read('support_email'),
                'phone' => Setting::read('support_phone'),
            ],
            // The store menu shows only the shelves that have something on them.
            'store_categories' => fn () => $this->storeCategories(),
            'sells_domains' => fn () => app(RegistrarManager::class)->tldsForSale()->isNotEmpty(),
            'currency_choice' => fn () => ['current' => Currencies::choose($request)->value, 'all' => Currencies::activeCodes()],
            // At the bottom of the store.
            'payment_methods' => fn () => array_values(array_map(
                fn (PaymentGateway $gateway) => $gateway->name(),
                app(GatewayManager::class)->usable(Currencies::choose($request)),
            )),
            'live_chat' => fn () => ['online' => app(ChatDesk::class)->isStaffOnline(), 'has_ai' => AiSettings::answersChats(app(ChatDesk::class)->isStaffOnline()), 'socket' => $this->socket()],
            'brand' => Branding::current(),
            'auth' => [
                'user' => fn () => $request->user() === null ? null : [
                    ...$request->user()->toArray(),
                    'avatar' => $request->user()->dengrwebAccount()?->avatar,
                ],
                'is_impersonated' => $request->user() !== null && Impersonation::by($request) !== null,
            ],
            // For the form that opens over the store pages.
            'login_options' => fn () => $request->user() !== null ? null : [
                'providers' => LoginSettings::enabledProviders(),
                'can_reset_password' => Features::enabled(Features::resetPasswords()),
                'can_use_link' => LoginSettings::allowsLink(),
                'password_rules' => Password::defaults()->toPasswordRulesString(),
            ],
            // The number next to Invoices in the menu.
            'unpaid_invoices' => fn () => (int) $request->user()?->invoices()->where('status', InvoiceStatus::Unpaid)->count(),
            'answered_tickets' => fn () => (int) $request->user()?->tickets()->where('status', TicketStatus::Answered)->count(),
            // For administrators and staff: tickets that wait for an answer.
            'open_tickets' => fn () => $request->user()?->isStaff() ? Ticket::query()->where('status', TicketStatus::Open)->count() : null,
            // An update brings this file before the table: no chats then, instead of no admin pages.
            'open_chats' => fn () => $request->user()?->isStaff() ? rescue(fn () => Chat::query()->where('status', TicketStatus::Open)->count(), report: false) : null,
            // The same for the staff: what waits for them.
            'staff_todo' => fn () => $request->user()?->role === UserRole::Admin ? [
                'services' => Service::query()->tap(Service::needingAttention(...))->count(),
                'domains' => Domain::query()->tap(Domain::needingAttention(...))->count(),
                'invoices' => Invoice::query()->tap(Invoice::toCheck(...))->count(),
                'transfers' => ServiceTransfer::query()->tap(ServiceTransfer::needingAttention(...))->count(),
            ] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{key: string, host: string|null, port: int|null}|null null without a WebSocket server */
    private function socket(): ?array
    {
        $reverb = (array) config('broadcasting.connections.reverb');
        if (config('broadcasting.default') !== 'reverb' || blank($reverb['key'] ?? null)) {
            return null;
        }
        $port = $reverb['browser']['port'] ?? null;

        return ['key' => $reverb['key'], 'host' => $reverb['browser']['host'] ?? null, 'port' => $port === null ? null : (int) $port];
    }

    /** @return list<array{value: string, label: string, description: string}> in the order of the enum */
    private function storeCategories(): array
    {
        $used = Plan::query()->where('is_public', true)->distinct()->toBase()->pluck('category')->all();

        return array_values(array_map(
            fn (PlanCategory $category) => $category->toArray(),
            array_filter(PlanCategory::cases(), fn (PlanCategory $category) => in_array($category->value, $used, true)),
        ));
    }
}
