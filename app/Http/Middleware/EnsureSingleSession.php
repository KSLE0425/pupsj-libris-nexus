<?php

namespace App\Http\Middleware;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * One active session per account.
 *
 * Laravel's AuthenticateSession stores a fingerprint of the account's
 * password hash in each session and logs the session out once the
 * fingerprint stops matching. Every login calls logoutOtherDevices()
 * (see App\Services\SingleSession), which rehashes the password, so every
 * older session on other devices ends on its next request.
 *
 * This subclass only adds a message explaining why the user was signed out.
 * It is registered as the 'auth.session' middleware in bootstrap/app.php.
 */
class EnsureSingleSession extends AuthenticateSession
{
    protected function logout($request)
    {
        $this->guard()->logoutCurrentDevice();

        $request->session()->flush();

        $request->session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag([
            'session' => 'You were signed out because your account was signed in on another device, or its password was changed.',
        ])));

        throw new AuthenticationException(
            'Unauthenticated.', [$this->auth->getDefaultDriver()], $this->redirectTo($request)
        );
    }
}
