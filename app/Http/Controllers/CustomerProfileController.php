<?php

namespace App\Http\Controllers;

use App\Rules\ValidPhone;
use App\Services\InvoiceService;
use App\Support\Audit;
use App\Support\BusinessAccount;
use App\Support\PasswordRules;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Customer profile & security. Accounts created before phone numbers were required keep working and can add one
 * here; only the signed-in customer's own row is ever updated (no user id is accepted from the request).
 * Email changes are not offered here because they would need a fresh OTP verification flow.
 */
class CustomerProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('dashboard.profile', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone_country' => ['required', 'string', 'in:'.implode(',', array_keys(config('phone.countries')))],
            'phone' => ['required', 'string', 'max:24', new ValidPhone],
        ]);

        $user = $request->user();
        $user->forceFill(['name' => trim($data['name']), 'phone' => PhoneNumber::normalise($data['phone_country'], $data['phone'])]);
        $changed = array_keys($user->getDirty());
        $user->save();

        if ($changed) {
            Audit::log('customer.profile.updated', $user, ['fields' => $changed], $user->id); // field names only, never values
        }

        return redirect()->route('dashboard.profile')->with('success', 'Profile saved.');
    }

    /** Saved billing details used on every invoice (no user id is accepted from the request). */
    public function billing(Request $request, InvoiceService $invoices): RedirectResponse
    {
        // GSTIN only for India, tax / VAT ID only elsewhere; a business account in India must keep its GSTIN.
        BusinessAccount::normalise($request);
        $user = $request->user();
        $data = $request->validateWithBag('billing', BusinessAccount::rules($user->account_type === 'business') + [
            'billing_company' => ['nullable', 'string', 'max:150'],
            'gstin' => ['nullable', 'string', 'regex:'.BusinessAccount::GSTIN_REGEX],
            'tax_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9.\/-]{4,40}$/'],
            'billing_address' => ['required', 'string', 'max:500'],
            'billing_city' => ['required', 'string', 'max:80'],
            'billing_state' => ['required', 'string', 'max:80'],
            'billing_postcode' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9 -]{3,12}$/'],
            'billing_country' => ['required', 'string', 'in:'.implode(',', array_keys(self::COUNTRIES))],
        ], BusinessAccount::messages());

        $data['gstin'] ??= null;
        $data['tax_id'] ??= null;
        $user->forceFill($data);
        $changed = array_keys($user->getDirty());
        $user->save();
        if ($changed) {
            Audit::log('customer.billing.updated', $user, ['fields' => $changed], $user->id);
            // A GSTIN added before paying turns the unpaid proforma into a GST invoice. Paid invoices never change.
            $invoices->refreshUnpaid($user);
        }

        $back = $request->input('return') === 'checkout' ? route('checkout') : route('dashboard.profile').'#billing';

        return redirect()->to($back)->with('success', 'Billing details saved.');
    }

    public const COUNTRIES = ['IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'AE' => 'United Arab Emirates', 'SG' => 'Singapore', 'CA' => 'Canada', 'AU' => 'Australia', 'DE' => 'Germany', 'NP' => 'Nepal', 'BD' => 'Bangladesh'];

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRules::customer(), 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        Auth::logoutOtherDevices($data['password']);
        $request->session()->regenerate();
        Audit::log('customer.password.changed', $user, [], $user->id);

        return redirect()->route('dashboard.profile')->with('success', 'Password changed. Other signed-in sessions were signed out.');
    }
}
