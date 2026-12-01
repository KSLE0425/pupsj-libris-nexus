<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        $this->configureRateLimiting();
    }

    /**
     * Brute-force protection for login, OTP, password-reset and registration
     * forms, plus a general limit for the JSON API. Used by the 'throttle:<name>'
     * middleware in routes/web.php and routes/api.php.
     */
    private function configureRateLimiting(): void
    {
        // Form posts that hit a limit go back to the form with a readable error
        // instead of a bare "429 Too Many Requests" page.
        $tooMany = fn (string $message) => function (Request $request, array $headers) use ($message) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 429, $headers);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation', 'faculty_password', 'faculty_password_confirmation', 'code', 'otp_code']))
                ->withErrors(['throttle' => $message]);
        };

        $loginName = fn (Request $request) => strtolower(trim((string) (
            $request->input('email')
            ?? $request->input('student_number')
            ?? $request->input('employee_id')
            ?? $request->input('identifier')
            ?? ''
        )));

        // Admin, student and faculty portal logins.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.$loginName($request).'|'.$request->ip())
                ->response($tooMany('Too many login attempts. Please wait a minute and try again.')),
            Limit::perMinute(20)->by('login-ip:'.$request->ip())
                ->response($tooMany('Too many login attempts from this device. Please wait a minute and try again.')),
        ]);

        // The kiosk is one shared machine (one IP) used by everyone in line, so
        // the per-device cap is higher. The per-account limit stays strict.
        RateLimiter::for('kiosk-login', fn (Request $request) => [
            Limit::perMinute(5)->by('kiosk-login:'.$loginName($request).'|'.$request->ip())
                ->response($tooMany('Too many sign-in attempts for this account. Please wait a minute and try again.')),
            Limit::perMinute(60)->by('kiosk-login-ip:'.$request->ip())
                ->response($tooMany('Too many sign-in attempts. Please wait a minute and try again.')),
        ]);

        // Checking a 6-digit code (OTP) or a reset token.
        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(5)->by('otp-verify:'.$request->ip())
            ->response($tooMany('Too many verification attempts. Please wait a minute and try again.')));

        // Anything that sends an email: OTP codes and password-reset links.
        RateLimiter::for('email-send', fn (Request $request) => [
            Limit::perMinute(3)->by('email-send:'.$request->ip())
                ->response($tooMany('Too many requests. Please wait a minute before requesting another email.')),
            Limit::perHour(20)->by('email-send-hour:'.$request->ip())
                ->response($tooMany('Too many requests. Please try again later.')),
        ]);

        // Account registration (each one sends an email and uploads a file).
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(5)->by('register:'.$request->ip())
            ->response($tooMany('Too many registration attempts. Please wait a minute and try again.')));

        // JSON API (token-authenticated).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // Endpoints that call the paid Anthropic API.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(10)->by('ai:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));
    }
}
