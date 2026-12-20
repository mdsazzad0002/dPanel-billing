<?php

namespace App\Enums;

/** How far an order is: its payment and its items together. */
enum OrderStage: string
{
    case Unpaid = 'unpaid';
    /** Paid, and we are busy with it. */
    case Working = 'working';
    /** Paid, but something did not work and the staff have to look. */
    case Problem = 'problem';
    case Done = 'done';
    case Cancelled = 'cancelled';
}
