<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Credit;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Selling;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/** Who sends a new customer gets credit, once, for the first order of that customer. */
class Referrals
{
    public const COOKIE = 'reference';

    /** Made when somebody first asks for their link. */
    public function code(User $user): string
    {
        while ($user->referral_code === null) {
            try {
                // No letters that look like digits.
                $user->forceFill(['referral_code' => Str::lower(Str::random(8))])->save();
            } catch (UniqueConstraintViolationException) {
                $user->referral_code = null;
            }
        }

        return $user->referral_code;
    }

    /** A new account, made in a browser that came with a link. */
    public function joined(User $user, mixed $code): void
    {
        if (! is_string($code) || $code === '' || $user->referred_by !== null) {
            return;
        }
        $from = User::query()->where('referral_code', $code)->whereKeyNot($user->id)->value('id');
        if ($from !== null) {
            $user->forceFill(['referred_by' => $from])->save();
        }
    }

    /** Call it in the transaction that marks the invoice as paid. */
    public function paid(Invoice $invoice, Payment $payment, CreditLedger $credits): void
    {
        $percent = Selling::referralPercent();
        $from = $percent > 0 && $invoice->user->referred_by !== null ? User::query()->find($invoice->user->referred_by) : null;
        if ($from === null || $invoice->user->invoices()->whereKeyNot($invoice->id)->whereIn('status', [InvoiceStatus::Paid, InvoiceStatus::Refunded])->exists()) {
            return;
        }
        $step = $invoice->currency->step();
        // Without tax: that is not ours.
        $amount = intdiv(($invoice->subtotal - $invoice->discount) * $percent, 100 * $step) * $step;
        if ($amount > 0) {
            $credits->change($from, $invoice->currency, $amount, "Reference: first order of {$invoice->user->name}", payment: $payment);
        }
    }

    /** The order was given back, so the credit goes too, as far as it is still there. */
    public function refunded(Invoice $invoice, CreditLedger $credits): void
    {
        $rewards = Credit::query()->whereIn('payment_id', $invoice->payments()->select('id'))->where('user_id', '!=', $invoice->user_id)->where('amount', '>', 0)->get();
        foreach ($rewards as $reward) {
            $from = $credits->lock($reward->user_id);
            $amount = min($reward->amount, $credits->balance($from, $reward->currency));
            if ($amount > 0) {
                $credits->change($from, $reward->currency, -$amount, "Reference: the order of {$invoice->user->name} was refunded");
            }
        }
    }
}
