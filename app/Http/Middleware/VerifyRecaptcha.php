<?php

namespace App\Http\Middleware;

use App\Services\Recaptcha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Protects public forms with reCAPTCHA while it is switched on in Admin → Settings → Security. */
class VerifyRecaptcha
{
    public function __construct(private Recaptcha $recaptcha) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->recaptcha->enabled() && ! $this->recaptcha->passes($request->input(Recaptcha::FIELD))) {
            throw ValidationException::withMessages([Recaptcha::FIELD => 'Please tick "I\'m not a robot" and try again.']);
        }

        return $next($request);
    }
}
