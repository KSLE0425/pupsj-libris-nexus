<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Services\ReservationSettings;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Runs every minute (routes/console.php). Follows the admin's reservation settings:
 *  - Reservations turned off: every open reservation is expired, so no book stays held.
 *  - Reservations on: a pending reservation expires once its pick-up window passes
 *    (the stored deadline, or the current "Reservation Expiry Time" if the admin
 *    has since shortened it). A "ready" reservation expires at its stored deadline.
 */
class ExpireReservations extends Command
{
    protected $signature = 'reservations:expire';

    protected $description = 'Expire reservations whose pick-up window has passed (uses the admin reservation settings)';

    public function handle(): int
    {
        if (! ReservationSettings::enabled()) {
            $count = Reservation::whereIn('status', ['pending', 'ready'])->update(['status' => 'expired']);

            if ($count > 0) {
                $this->info("Reservations are turned off: expired {$count} open reservation(s).");
            }

            return self::SUCCESS;
        }

        $now    = now();
        $cutoff = $now->copy()->subMinutes(ReservationSettings::expiryMinutes());

        $pending = Reservation::where('status', 'pending')
            ->where(function (Builder $q) use ($now, $cutoff) {
                $q->where(fn (Builder $q) => $q->whereNotNull('expires_at')->where('expires_at', '<', $now))
                    ->orWhere(fn (Builder $q) => $q->whereNotNull('reserved_at')->where('reserved_at', '<=', $cutoff))
                    ->orWhere(fn (Builder $q) => $q->whereNull('reserved_at')->where('created_at', '<=', $cutoff));
            })
            ->update(['status' => 'expired']);

        $ready = Reservation::where('status', 'ready')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->update(['status' => 'expired']);

        if ($pending + $ready > 0) {
            $this->info('Expired ' . ($pending + $ready) . ' reservation(s).');
        }

        return self::SUCCESS;
    }
}
