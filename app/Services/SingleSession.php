<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Enforces one signed-in device per account.
 *
 * Call endOtherSessions() right after a successful login. Routes protected by
 * the 'auth.session' middleware (App\Http\Middleware\EnsureSingleSession) then
 * reject every older session of that account on its next request.
 */
class SingleSession
{
    public static function endOtherSessions(Request $request, string $guard, string $password): void
    {
        $auth = Auth::guard($guard);

        // Rehashes the password with a new salt (the password itself doesn't
        // change). Older sessions still hold the old hash fingerprint, so
        // the auth.session middleware logs them out.
        $auth->logoutOtherDevices($password);

        // login() saved the old fingerprint in *this* session. Replace it with
        // the new one so the session that just signed in stays valid.
        $request->session()->put(
            'password_hash_'.$guard,
            $auth->hashPasswordForCookie($auth->user()->getAuthPassword())
        );
    }
}
