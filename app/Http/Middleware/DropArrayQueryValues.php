<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * No page reads a list from its address, so "?q[]=x" is always malformed. Such values are dropped here, once, instead of
 * every search box and filter checking for them. Form bodies are not touched.
 */
class DropArrayQueryValues
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query->all() as $key => $value) {
            if (is_array($value)) {
                $request->query->remove($key);
            }
        }

        return $next($request);
    }
}
