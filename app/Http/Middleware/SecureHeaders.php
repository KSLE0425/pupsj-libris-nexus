<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response (OWASP ZAP "missing header" findings).
 *
 * The Content-Security-Policy lists every outside host the views load from.
 * If a page starts loading something from a new CDN, add that host here or
 * the browser will block it (look for "Refused to load" in the console).
 */
class SecureHeaders
{
    private const CONTENT_SECURITY_POLICY = [
        "default-src 'self'",
        // 'unsafe-inline': the views use inline <script> blocks and onclick="" handlers.
        // jsDelivr: Bootstrap, Chart.js, jsQR. unpkg: htmx (admin layout), ZXing.
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net",
        "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net",
        // Book covers come from Open Library and Google Books (some over plain http),
        // backgrounds from Unsplash/Pexels, QR codes and icons as data: URIs.
        "img-src 'self' data: blob: https: http:",
        "media-src 'self' blob:",
        "connect-src 'self'",
        "frame-src 'self'",
        "object-src 'none'",
        "frame-ancestors 'self'",
        "base-uri 'self'",
        "form-action 'self'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // CSP only applies to pages. Leaving it off PDFs and downloads keeps the
        // browser's built-in PDF viewer working for exported reports.
        // Laravel's debug error page (APP_DEBUG=true only) runs Alpine.js, which needs
        // eval; skip the policy there so local error pages stay usable.
        $isDebugErrorPage = config('app.debug') && property_exists($response, 'exception') && $response->exception;

        if ($this->isHtml($response) && ! $isDebugErrorPage && ! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', implode('; ', self::CONTENT_SECURITY_POLICY));
        }

        return $response;
    }

    private function isHtml(Response $response): bool
    {
        $type = (string) $response->headers->get('Content-Type', '');

        return $type === '' || str_contains($type, 'text/html');
    }
}
