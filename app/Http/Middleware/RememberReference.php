<?php

namespace App\Http\Middleware;

use App\Services\Billing\Referrals;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** A visitor who came with the link of a customer (`/?ref=code`) may register days later. */
class RememberReference
{
    private const DAYS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->query('ref');
        if ($request->isMethod('GET') && is_string($code) && preg_match('/^[a-z0-9]{8}$/D', $code) === 1 && $request->user() === null) {
            Cookie::queue(Referrals::COOKIE, $code, self::DAYS * 24 * 60);
        }

        return $next($request);
    }
}
