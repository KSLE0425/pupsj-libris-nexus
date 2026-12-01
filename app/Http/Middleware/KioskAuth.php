<?php

namespace App\Http\Middleware;

use App\Http\Controllers\KioskController;
use App\Models\Faculty;
use App\Models\Student;
use Closure;
use Illuminate\Http\Request;

class KioskAuth
{
    public function handle(Request $request, Closure $next)
    {
        if (! (session('kiosk_authenticated') && session('kiosk_user_id') && session('kiosk_guard'))) {
            // Remember the kiosk page (e.g. "Return a Book") so sign-in can continue there.
            // Only the path is stored, so the redirect can never leave this site.
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                session(['kiosk_intended' => $request->getRequestUri()]);
            }

            return redirect()->route('kiosk.sign-in');
        }

        // Shared terminal: sign the patron out after a few idle minutes, so the
        // next person in line can't borrow under their account.
        $idleMinutes  = (int) config('kiosk.idle_minutes', 5);
        $lastActivity = (int) session('kiosk_last_activity', 0);

        if ($idleMinutes > 0 && $lastActivity > 0 && now()->timestamp - $lastActivity > $idleMinutes * 60) {
            KioskController::endKioskSession($request);

            return redirect()->route('kiosk.sign-in')->withErrors([
                'identifier' => 'You were signed out after ' . $idleMinutes . ' minutes of inactivity. Please sign in again.',
            ]);
        }

        // The account must still exist (not archived) and still be allowed to use the kiosk.
        $user = session('kiosk_guard') === 'faculty'
            ? Faculty::find(session('kiosk_user_id'))
            : Student::find(session('kiosk_user_id'));

        if (! $user || ! in_array($user->status, ['approved', 'active', 'inactive'], true)) {
            KioskController::endKioskSession($request);

            return redirect()->route('kiosk.sign-in')->withErrors([
                'identifier' => 'Your kiosk session has ended. Please sign in again.',
            ]);
        }

        session(['kiosk_last_activity' => now()->timestamp]);

        return $next($request);
    }
}
