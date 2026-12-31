<?php

use App\Http\Middleware\AddFaqSchema;
use App\Http\Middleware\BlockWritesWhileImpersonating;
use App\Http\Middleware\CleanOldInput;
use App\Http\Middleware\ConfirmStaffAccess;
use App\Http\Middleware\DropArrayQueryValues;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\ResolveStaffPortal;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SignOutDisabledAccounts;
use App\Http\Middleware\VerifyRecaptcha;
use App\Services\OrderException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // MCP endpoint: token-authenticated, stateless — deliberately outside the `web` group (no session/CSRF).
        then: function () {
            Route::group([], base_path('routes/mcp.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [SecurityHeaders::class, AddFaqSchema::class, DropArrayQueryValues::class, CleanOldInput::class, SignOutDisabledAccounts::class, BlockWritesWhileImpersonating::class]);
        // Reject requests whose Host header is not the configured app host (host-header poisoning of
        // generated URLs / reset links). Skipped for local/testing so dev and tests are unaffected.
        if (! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)) {
            $middleware->trustHosts(at: function () {
                $host = parse_url((string) config('app.url'), PHP_URL_HOST);

                return $host ? ['^'.preg_quote($host, '/').'$'] : [];
            });
        }
        $middleware->prepend(ForceHttps::class);
        $middleware->alias([
            'recaptcha' => VerifyRecaptcha::class,
            'staff' => EnsureStaff::class,
            'permission' => RequirePermission::class,
            'staff.portal' => ResolveStaffPortal::class,
            'staff.reauth' => ConfirmStaffAccess::class,
            'impersonation.readonly' => BlockWritesWhileImpersonating::class,
            // Same as Laravel's, but staff "View as client" sessions skip the customer email OTP.
            'verified' => EnsureEmailIsVerified::class,
        ]);
        // Gateway webhooks are authenticated by signature, not CSRF/session.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        // The admin area does not use the `auth` middleware (EnsureStaff guards it with the separate `staff` guard).
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A business rule stopped the action (e.g. order not paid or not accepted): explain it instead of a 500 page.
        $exceptions->render(function (OrderException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage())->with('error_order', $e->orderId);
        });
        // Never flash secrets back into the session when a form fails validation.
        $exceptions->dontFlash([
            'current_password', 'password', 'password_confirmation', 'ai_api_key', 'setup', 'secret', 'api_key', 'code',
            'ssh_password', 'ssh_credential', 'root_password', 'root_password_confirmation', 'g-recaptcha-response',
            // Secret fields of Admin → Settings (SecurityRulesTest checks that none is missing).
            'gateway__razorpay__key_secret', 'gateway__razorpay__webhook_secret', 'gateway__dodo__api_key', 'gateway__dodo__webhook_secret',
            'telegram__bot_token', 'smtp__password', 'security__recaptcha__secret_key', 'usdt__trongrid_key',
            // Not secrets, but someone may paste a private key here by mistake.
            'usdt__trc20__address', 'usdt__bep20__address',
        ]);
    })->create();
