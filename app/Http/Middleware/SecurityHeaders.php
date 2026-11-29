<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // CSP: in dev mode, assets come from Vite (127.0.0.1:5173) and storage URLs are
        // generated from APP_URL which may differ from the artisan serve port, so all
        // localhost origins are allowed. In production all assets are built into
        // public/build and served from 'self', so we can be strict.
        // blob: worker-src is required by Reverb's WebSocket client.
        $origins = app()->environment('local', 'development') ? ' http://localhost:* http://127.0.0.1:*' : '';

        // Horizon's dashboard compiles its Vue templates at runtime and loads its font
        // from Bunny Fonts. Only its own (super-admin gated) pages get these allowances.
        $horizonPath = trim(config('horizon.path', 'horizon'), '/');
        $isHorizon = $request->is($horizonPath, $horizonPath.'/*');
        $eval = $isHorizon ? " 'unsafe-eval'" : '';
        $fonts = $isHorizon ? ' https://fonts.bunny.net' : '';

        $csp = implode('; ', [
            "default-src 'self'{$origins}",
            "script-src 'self'{$origins} 'unsafe-inline'{$eval}",
            "style-src 'self'{$origins} 'unsafe-inline'{$fonts}",
            "img-src 'self'{$origins} data: blob: https:",
            "font-src 'self'{$origins} data:{$fonts}",
            "connect-src 'self'{$origins} ws: wss:",
            "worker-src 'self' blob:",
            "frame-ancestors 'none'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }
}
