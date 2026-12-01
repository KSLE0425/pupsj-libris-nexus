<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Removes "X-Powered-By: PHP/8.x", which tells attackers the exact PHP version.
 *
 * PHP adds that header itself (php.ini expose_php = On), outside Laravel's
 * response object, so header_remove() is what actually drops it. Setting
 * expose_php = Off in php.ini does the same for every PHP script on the server.
 */
class RemovePoweredByHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
