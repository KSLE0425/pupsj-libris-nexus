<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'kiosk.auth'   => \App\Http\Middleware\KioskAuth::class,
            // Kiosk pages only open on registered library terminals (not on phones).
            'kiosk.device' => \App\Http\Middleware\EnsureKioskTerminal::class,
            // One active session per account: an older session ends when the account signs in elsewhere.
            'auth.session' => \App\Http\Middleware\EnsureSingleSession::class,
        ]);

        // Global: security headers and no PHP version leak on every response (web + API).
        $middleware->append([
            \App\Http\Middleware\SecureHeaders::class,
            \App\Http\Middleware\RemovePoweredByHeader::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            // Pick the login page from the guard that failed first, then from the URL.
            // (Admin pages such as /dashboard and /users have no /admin prefix.)
            $guards = $e->guards();

            if (in_array('student', $guards, true) || $request->is('student') || $request->is('student/*')) {
                return redirect()->guest(route('student.login'));
            }

            if (in_array('faculty', $guards, true) || $request->is('faculty') || $request->is('faculty/*')) {
                return redirect()->guest(route('faculty.login'));
            }

            if (in_array('web', $guards, true) || $request->is('admin') || $request->is('admin/*')) {
                return redirect()->guest(route('admin.login'));
            }

            return redirect()->guest(route('login'));
        });

        // Expired CSRF token (e.g. a login page left open past SESSION_LIFETIME): send the
        // user back to the form with a message instead of the bare "419 Page Expired" page.
        // Laravel converts TokenMismatchException into HttpException(419) *before* render
        // callbacks run, so the callback has to match the 419, not TokenMismatchException.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, $request) {
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof \Illuminate\Session\TokenMismatchException) {
                return null; // every other HTTP error renders normally
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Your session has expired. Please refresh the page and try again.',
                    'errors'  => [
                        'session' => ['Your session has expired. Please refresh the page and try again.'],
                    ],
                ], 419);
            }

            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->withErrors(['session' => 'Your session has expired. Please try submitting the form again.']);
        });

    })->create();
