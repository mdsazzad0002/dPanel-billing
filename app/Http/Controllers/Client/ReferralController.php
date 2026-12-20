<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\Referrals;
use App\Support\Selling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A customer's own link, and who came with it. */
class ReferralController extends Controller
{
    public function __invoke(Request $request, Referrals $referrals, CreditLedger $credits): Response
    {
        $user = $request->user();

        return Inertia::render('client/Referrals', [
            'link' => route('home', ['ref' => $referrals->code($user)]),
            'percent' => Selling::referralPercent(),
            'credit' => (object) $credits->balances($user),
            // Only the name: what they bought is between them and us.
            'people' => $user->referredUsers()->withExists(['invoices as has_ordered' => fn (Builder $query) => $query->whereNotNull('paid_at')])
                ->latest('id')->paginate(20)->through(fn (User $person) => [
                    ...$person->only(['id', 'name', 'has_ordered']), 'created_at' => $person->created_at?->toIso8601String(),
                ]),
        ]);
    }
}
