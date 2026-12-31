<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account switched off by staff loses its open customer session on its next request; the sign-in form only stops
 * new ones. The same goes for a client view ("View as client") opened by a staff member who is disabled since.
 * The staff area has its own check (EnsureStaff) and so has the MCP endpoint (McpController).
 */
class SignOutDisabledAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();
        if (! $user || (($user->is_active ?? true) && ! $this->viewerDisabled($request))) {
            return $next($request);
        }

        $guard->logout();
        $request->session()->forget(['impersonator_id', 'impersonated_user_id', 'impersonated_at']);
        if (Auth::guard('staff')->guest()) {
            $request->session()->invalidate();
        }
        $request->session()->regenerateToken();

        // A staff page (EnsureStaff has let it through already) only loses the customer session in the same browser.
        if (Auth::getDefaultDriver() === 'staff') {
            return $next($request);
        }

        throw new AuthenticationException('Unauthenticated.', ['web'], route('login'));
    }

    private function viewerDisabled(Request $request): bool
    {
        $staffId = $request->session()->get('impersonator_id');

        return $staffId && User::find($staffId)?->isStaff() === false;
    }
}
