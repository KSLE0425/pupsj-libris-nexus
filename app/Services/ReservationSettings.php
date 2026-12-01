<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Reservation rules set by the admin on Transactions → Configuration.
 *
 *   reservations_enabled            '1' / '0'  (default on)
 *   reservation_expiry_minutes      how long a patron has to pick up a held book
 */
class ReservationSettings
{
    public const DEFAULT_EXPIRY_MINUTES = 5;

    public const MAX_EXPIRY_MINUTES = 10080; // 7 days

    public const DISABLED_MESSAGE = 'Book reservations are currently turned off by the library.';

    public static function enabled(): bool
    {
        return Setting::getValue('reservations_enabled', '1') === '1';
    }

    public static function expiryMinutes(): int
    {
        $minutes = (int) Setting::getValue('reservation_expiry_minutes', self::DEFAULT_EXPIRY_MINUTES);

        return max(1, min($minutes, self::MAX_EXPIRY_MINUTES));
    }

    /** "5 minutes", "1 minute", "2 hours", "1 hour 30 minutes" — for messages shown to patrons. */
    public static function expiryLabel(?int $minutes = null): string
    {
        $minutes ??= self::expiryMinutes();
        $hours = intdiv($minutes, 60);
        $rest  = $minutes % 60;

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
        }
        if ($rest > 0 || $hours === 0) {
            $parts[] = $rest . ' ' . ($rest === 1 ? 'minute' : 'minutes');
        }

        return implode(' ', $parts);
    }
}
