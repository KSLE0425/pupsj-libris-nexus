<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\KioskTerminal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lets an admin register the browser they are using as a kiosk terminal,
 * unregister it, or revoke every registered terminal at once.
 * Typical setup: sign in as admin on the kiosk PC, click "Register this
 * browser", then sign out of the admin portal.
 */
class KioskTerminalController extends Controller
{
    public function register(Request $request)
    {
        $this->log('kiosk_terminal_registered', 'registered a browser as a kiosk terminal', $request);

        return back()
            ->withCookie(KioskTerminal::makeCookie($request))
            ->with('kiosk_terminal_status', 'This browser is now registered as a kiosk terminal. You can sign out of the admin portal and open the kiosk.');
    }

    public function unregister(Request $request)
    {
        $this->log('kiosk_terminal_unregistered', 'unregistered a kiosk terminal browser', $request);

        return back()
            ->withCookie(KioskTerminal::forgetCookie())
            ->with('kiosk_terminal_status', 'This browser is no longer a kiosk terminal.');
    }

    public function revokeAll(Request $request)
    {
        KioskTerminal::revokeAll();

        $this->log('kiosk_terminals_revoked', 'revoked all registered kiosk terminals', $request);

        return back()->with('kiosk_terminal_status', 'All kiosk terminals were revoked. Register each kiosk browser again to restore access.');
    }

    private function log(string $action, string $what, Request $request): void
    {
        $admin = Auth::guard('web')->user();
        $name  = $admin->name ?? $admin->email ?? 'Admin';

        AuditLogger::log($action, 'Administrator ' . $name . ' ' . $what, [
            'performer_name' => $name,
            'ip'             => $request->ip(),
            'user_agent'     => substr((string) $request->userAgent(), 0, 255),
        ], 'settings', 'admin', $admin?->id);
    }
}
