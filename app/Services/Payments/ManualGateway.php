<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Services\Billing\PaymentRecorder;

/** The customer sends the money themselves; the staff check that it arrived. */
class ManualGateway implements PaymentGateway
{
    /** Believe the customer: see PaymentRecorder::claim. */
    public const AUTO_APPROVE = 'auto_approve';

    public function key(): string
    {
        return PaymentRecorder::MANUAL;
    }

    public function name(): string
    {
        return 'Manual payment';
    }

    public function currencies(): array
    {
        return Currency::cases();
    }

    public function fields(): array
    {
        return [
            ['name' => 'instructions', 'label' => 'How to pay (bank account, bKash or Nagad number)', 'type' => 'textarea'],
            ['name' => self::AUTO_APPROVE, 'label' => 'Approve by itself: hosting is made as soon as a customer enters a transaction ID. Nobody checks first that the money arrived, so anyone can type a false one. Orders with a domain still wait for you.', 'type' => 'checkbox'],
        ];
    }
}
