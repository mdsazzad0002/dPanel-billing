<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Makes what was just paid for right after the page is sent, so a customer
 * does not wait for cron. The jobs are in the queue as always: what fails here
 * or takes too long is tried again by cron.
 */
class OrderWorker
{
    public const QUEUE = 'orders';

    public static function afterResponse(): void
    {
        // Cron works through the queue itself.
        if (! app()->runningInConsole()) {
            defer(self::work(...), 'order-worker');
        }
    }

    public static function work(): void
    {
        Artisan::call('queue:work', ['--queue' => self::QUEUE, '--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]);
    }
}
