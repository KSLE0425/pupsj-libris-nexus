<?php

namespace App\Http\Middleware;

use App\Services\KioskTerminal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * Only lets approved library terminals reach the kiosk pages, so patrons
 * can't borrow or return books from their own phones or laptops.
 * Signed-in admins are let through so they can test the kiosk.
 */
class EnsureKioskTerminal
{
    public function handle(Request $request, Closure $next)
    {
        if (KioskTerminal::hasValidCookie($request)) {
            // Renew the registration so a terminal in daily use never expires.
            Cookie::queue(KioskTerminal::makeCookie($request));

            return $next($request);
        }

        if (KioskTerminal::ipIsAllowed($request) || Auth::guard('web')->check()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'The kiosk can only be used on the library\'s kiosk terminal.',
            ], 403);
        }

        return response()->view('kiosk.not-terminal', [], 403);
    }
}
