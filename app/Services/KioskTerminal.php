<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Decides whether a request comes from an approved library kiosk terminal.
 *
 * A terminal is approved when its IP is in config('kiosk.allowed_ips'), or
 * when an admin registered the browser, which stores a signed cookie. The
 * cookie value is an HMAC of a secret kept in the settings table, so
 * rotating that secret ("Revoke all terminals") invalidates every
 * registered browser at once.
 */
class KioskTerminal
{
    private const SECRET_KEY = 'kiosk_terminal_secret';

    public static function allows(Request $request): bool
    {
        return static::ipIsAllowed($request) || static::hasValidCookie($request);
    }

    public static function ipIsAllowed(Request $request): bool
    {
        $ips = config('kiosk.allowed_ips', []);

        return $ips !== [] && IpUtils::checkIp((string) $request->ip(), $ips);
    }

    public static function hasValidCookie(Request $request): bool
    {
        $value = $request->cookie(config('kiosk.cookie'));

        return is_string($value) && $value !== '' && hash_equals(static::expectedCookieValue(), $value);
    }

    /** Cookie that registers the current browser as a kiosk terminal. */
    public static function makeCookie(Request $request): SymfonyCookie
    {
        return Cookie::make(
            config('kiosk.cookie'),
            static::expectedCookieValue(),
            (int) config('kiosk.cookie_days', 365) * 24 * 60,
            '/',
            null,
            $request->isSecure(),
            true,   // HttpOnly: page scripts can't read or copy it
            false,
            'lax'
        );
    }

    public static function forgetCookie(): SymfonyCookie
    {
        return Cookie::forget(config('kiosk.cookie'));
    }

    /** Invalidates every registered terminal. Each one must be registered again. */
    public static function revokeAll(): void
    {
        Setting::setValue(self::SECRET_KEY, Str::random(64), 'security');
    }

    private static function expectedCookieValue(): string
    {
        return hash_hmac('sha256', 'kiosk-terminal', static::secret());
    }

    private static function secret(): string
    {
        $secret = Setting::getValue(self::SECRET_KEY);

        if (! is_string($secret) || $secret === '') {
            $secret = Str::random(64);
            Setting::setValue(self::SECRET_KEY, $secret, 'security');
        }

        return $secret;
    }
}
