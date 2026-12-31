<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\ValidPhone;
use App\Services\OtpService;
use App\Support\Analytics;
use App\Support\BusinessAccount;
use App\Support\PasswordRules;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('pages.register');
    }

    public function store(Request $request, OtpService $otp): RedirectResponse
    {
        // Normalise first so uniqueness is case-insensitive on every database collation.
        if (is_string($email = $request->input('email'))) {
            $request->merge(['email' => strtolower(trim($email))]);
        }
        BusinessAccount::normalise($request);
        $request->mergeIfMissing(['account_type' => 'personal']);
        $isBusiness = $request->input('account_type') === 'business';

        $data = $request->validate([
            'account_type' => ['required', 'string', 'in:'.implode(',', array_keys(BusinessAccount::TYPES))],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone_country' => ['required', 'string', 'in:'.implode(',', array_keys(config('phone.countries')))],
            'phone' => ['required', 'string', 'max:24', new ValidPhone],
            'password' => ['required', 'confirmed', PasswordRules::customer()],
        ] + BusinessAccount::rules($isBusiness), BusinessAccount::messages());

        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower($data['email']),
            'phone' => PhoneNumber::normalise($data['phone_country'], $data['phone']),
            'password' => $data['password'],
        ]);
        // Account type and tax numbers are not mass assignable; only the validated values are stored.
        $user->forceFill($isBusiness ? [
            'account_type' => 'business',
            'billing_company' => trim($data['billing_company']),
            'billing_country' => $data['billing_country'],
            'gstin' => $data['billing_country'] === 'IN' ? $data['gstin'] : null,
            'tax_id' => $data['billing_country'] !== 'IN' ? ($data['tax_id'] ?? null) : null,
        ] : ['account_type' => 'personal'])->save();

        Auth::login($user); // fires Login event -> guest cart merge
        $request->session()->regenerate();
        Analytics::queue('sign_up', ['method' => 'email']);

        $status = $otp->issueWithStatus($user, $request->ip());

        return redirect()->route('verification.notice')->with(
            $status === OtpService::SENT ? 'status' : 'error',
            match ($status) {
                OtpService::SENT => 'We emailed you a 6-digit verification code.',
                OtpService::LOGGED_ONLY => 'Your account was created, but email delivery is not configured (the current mailer only writes messages to a log), so the code was not delivered to your inbox. A Super Admin must configure SMTP in Settings - Email (SMTP), then use "Resend code".',
                default => 'Your account was created, but we could not send the code. Please use "Resend code".',
            },
        );
    }
}
