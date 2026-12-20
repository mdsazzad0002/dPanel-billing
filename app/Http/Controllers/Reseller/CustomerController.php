<?php

namespace App\Http\Controllers\Reseller;

use App\Concerns\PresentsServices;
use App\Concerns\ProfileValidationRules;
use App\Concerns\ReadsListQuery;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AccountMade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The customers of a reseller; someone else's is a 404. */
class CustomerController extends Controller
{
    use PresentsServices, ProfileValidationRules, ReadsListQuery;

    public function index(Request $request): Response
    {
        $reseller = $request->user();
        $list = $this->listQuery($request, [], ['name', 'created_at']);

        return Inertia::render('reseller/customers/Index', [
            'customers' => $reseller->customers()
                ->when($list['search'] !== '', fn (Builder $query) => $query->whereAny(['name', 'email'], 'like', $this->like($list['search'])))
                ->withCount(['services as services_count' => fn (Builder $query) => $query->where('reseller_id', $reseller->id)->where('status', '!=', ServiceStatus::Terminated)])
                ->tap(fn ($query) => $this->sortList($query, $list))
                ->paginate(20)->withQueryString()->through(fn (User $customer) => [
                    ...$customer->only(['id', 'name', 'email', 'services_count']),
                    'created_at' => $customer->created_at?->toIso8601String(),
                ]),
            'list' => $list,
            'total' => $reseller->customers()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->profileRules(), ['email.unique' => __('This email already has an account here.')]);

        $customer = new User($data);
        // No password yet: they choose it with the link in the email.
        $customer->forceFill(['reseller_id' => $request->user()->id])->save();
        $this->sendLink($customer, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer added. They get an email to choose a password.')]);

        return to_route('reseller.customers.show', $customer->id);
    }

    public function show(Request $request, int $customer): Response
    {
        $customer = $request->user()->customers()->findOrFail($customer);

        return Inertia::render('reseller/customers/Show', [
            'customer' => [
                ...$customer->only(['id', 'name', 'email']),
                'has_login' => $customer->hasPassword() || $customer->email_verified_at !== null,
                'created_at' => $customer->created_at?->toIso8601String(),
            ],
            'services' => $request->user()->soldServices()->with('user')->where('user_id', $customer->id)->latest('id')->get()->map($this->soldServiceRow(...)),
        ]);
    }

    public function invite(Request $request, int $customer): RedirectResponse
    {
        $customer = $request->user()->customers()->findOrFail($customer);
        if ($customer->hasPassword() || $customer->email_verified_at !== null) {
            throw ValidationException::withMessages(['invite' => __('This customer has an account that works. They can use "Forgot password" on the login page.')]);
        }
        $this->sendLink($customer, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('The email was sent again.')]);

        return to_route('reseller.customers.show', $customer->id);
    }

    private function sendLink(User $customer, User $reseller): void
    {
        $customer->notify(new AccountMade(Password::broker()->createToken($customer), $reseller->tradeName()));
    }
}
