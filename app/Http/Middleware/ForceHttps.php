<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Production pages are only served over https. A proxy in front of the site (Cloudflare, cPanel) reports the
 * visitor's scheme in a header; honouring it avoids an endless redirect.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https') || $this->isHttps($request)) {
            return $next($request);
        }

        // The configured host, never the Host header (that is only checked later). 308 keeps a webhook's method and body.
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: $request->getHost();

        return redirect()->to('https://'.$host.$request->getRequestUri(), $request->isMethodSafe() ? 301 : 308);
    }

    private function isHttps(Request $request): bool
    {
        return $request->isSecure()
            || strtolower(trim(explode(',', (string) $request->header('X-Forwarded-Proto'))[0])) === 'https'
            || str_contains((string) $request->header('CF-Visitor'), '"scheme":"https"');
    }
}
