<?php

namespace App\Http\Controllers;

use App\Models\TopupRequest;
use App\Services\Notifier;
use App\Support\Audit;
use App\Support\Money;
use App\Support\SalesChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Add funds by UPI / bank: the client asks for an amount and pays through Sales; staff add the money once it has arrived. */
class WalletTopupController extends Controller
{
    public function store(Request $request, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ]);

        // Throttle open requests so the queue cannot be flooded.
        if (TopupRequest::where('user_id', $request->user()->id)->where('status', 'pending')->count() >= 5) {
            return back()->with('error', 'You already have several pending top-up requests. Please wait for the team to review them.');
        }

        $topup = TopupRequest::create([
            'user_id' => $request->user()->id,
            'amount_minor' => (int) round($data['amount'] * 100),
        ]);

        Audit::log('wallet.topup_requested', $topup);
        $notifier->admin('wallet_topup_request', "topup:{$topup->id}", "Wallet top-up request #{$topup->id}: ".Money::inr($topup->amount_minor).' from '.$request->user()->email);

        return redirect()->to(route('dashboard.wallet').'#add-funds')->with('success', SalesChat::enabled()
            ? 'Request saved. Now message Sales on WhatsApp to pay by UPI or bank transfer.'
            : 'Request saved. Our team will contact you with the payment details.');
    }
}
