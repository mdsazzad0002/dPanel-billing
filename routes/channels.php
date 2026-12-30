<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Every chat, for the people who answer. A visitor listens to chat.{channel}, a name that only they are told.
Broadcast::channel('support', fn (User $user): bool => $user->isStaff()
    && (! config('billing.require_staff_2fa') || $user->two_factor_confirmed_at !== null));
