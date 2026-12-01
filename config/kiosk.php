<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kiosk terminal access
    |--------------------------------------------------------------------------
    |
    | Kiosk pages (/kiosk/*) only open on approved library terminals, so
    | students cannot borrow or return books from their phones. A browser is
    | approved when an admin registers it (Operations → Configuration →
    | Kiosk Terminal Access), or when its IP address is listed below.
    | Signed-in admins can always open the kiosk pages to test them.
    |
    | KIOSK_ALLOWED_IPS takes a comma-separated list of IPs or CIDR ranges,
    | e.g. "192.168.1.50,192.168.1.60" or "192.168.10.0/28". Leave it empty
    | to rely on registered browsers only. Don't list 127.0.0.1 if the site
    | is reached through a tunnel or reverse proxy (ngrok, Cloudflare, …):
    | every remote visitor would then appear to come from 127.0.0.1.
    |
    */

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('KIOSK_ALLOWED_IPS', ''))
    ))),

    // Name of the cookie that marks a browser as a registered kiosk terminal.
    'cookie' => 'kiosk_terminal',

    // How long a registration lasts without use. Each kiosk visit renews it.
    'cookie_days' => 365,

    /*
    |--------------------------------------------------------------------------
    | Idle sign-out
    |--------------------------------------------------------------------------
    |
    | Signs a patron out of the kiosk after this many minutes without
    | activity, so the next person in line can't borrow under their account.
    | Set KIOSK_IDLE_MINUTES=0 to turn it off.
    |
    */

    'idle_minutes' => (int) env('KIOSK_IDLE_MINUTES', 5),

];
