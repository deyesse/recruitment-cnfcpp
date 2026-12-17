<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    /**
     * Handle an incoming request and attach hardened HTTP security headers.
     */
    public function handle(Request $request, Closure $next)
    {
        /** @var \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\Response $response */
        $response = $next($request);

        // Remove information disclosure headers
        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
            @header_remove('Server');
        }

        // Core clickjacking, MIME-sniffing, referrer, and isolation headers
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if ($request->isSecure() || app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Content Security Policy (include Vite dev origins only in local dev with hot file)
        $viteDevSources = '';
        $viteWsSources = '';
        if (app()->isLocal() && is_file(public_path('hot'))) {
            $hotUrl = trim((string) @file_get_contents(public_path('hot')));
            $viteDevSources = ' http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173';
            $viteWsSources = ' ws://localhost:5173 ws://127.0.0.1:5173 ws://[::1]:5173';
            if ($hotUrl !== '' && filter_var($hotUrl, FILTER_VALIDATE_URL)) {
                $viteDevSources .= ' ' . $hotUrl;
            }
        }

        $csp = implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "img-src 'self' data: blob: https://ui-avatars.com",
            "font-src 'self' https://fonts.bunny.net data:",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net" . $viteDevSources,
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'" . $viteDevSources,
            "connect-src 'self'" . $viteDevSources . $viteWsSources,
        ]);

        $response->headers->set('Content-Security-Policy', $csp);

        // Prevent caching of sensitive routes containing candidate PII or admin state
        if ($request->is('admin', 'admin/*', 'livewire/*', 'success', 'reprint', 'apply')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
