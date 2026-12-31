<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentReference;
use App\Models\TopupRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\InsufficientFundsException;
use App\Services\PaymentReferenceUsedException;
use App\Services\WalletService;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WalletController extends Controller
{
    public function __construct(private WalletService $wallets) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('wallet.view'), 403);

        $wallets = Wallet::with('user')->when(trim((string) $request->query('q')), fn ($q, $term) => $q->whereHas('user', fn ($u) => $u->where('email', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->orderByDesc('balance_minor')->paginate(10, ['*'], 'wallets')->withQueryString();
        $historySearch = trim((string) $request->query('tx_q'));
        $history = WalletTransaction::with(['wallet.user', 'actor'])->when($historySearch, fn ($q) => $q->where(fn ($w) => $w->where(fn ($s) => $s->search($historySearch))->orWhereHas('wallet.user', fn ($u) => $u->where('email', 'like', '%'.addcslashes($historySearch, '%_\\').'%'))))->latest('id')->paginate(10, ['*'], 'history')->withQueryString();

        return view('admin.wallet.index', [
            'topups' => TopupRequest::with('user')->orderByRaw("status = 'pending' desc")->latest('id')->paginate(10, ['*'], 'topups'),
            'wallets' => $wallets,
            'history' => $history,
        ]);
    }

    /**
     * Customer picker for the manual-adjustment form: name / email / phone lookup, customers only,
     * at most 8 rows, so it stays fast with tens of thousands of accounts. Same permission as adjust.
     */
    public function customers(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('wallet.create') || $request->user()->hasPermission('wallet.approve'), 403);
        $term = mb_substr(trim((string) $request->query('q')), 0, 100);
        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = preg_replace('/\D+/', '', $term);
        $prefix = addcslashes($term, '%_\\').'%';

        $rows = User::query()
            ->where('role', User::ROLE_CUSTOMER)
            ->where(function ($q) use ($like, $digits) {
                $q->where('email', 'like', $like)->orWhere('name', 'like', $like);
                if (strlen($digits) >= 4) {
                    $q->orWhere('phone', 'like', '%'.$digits.'%');
                }
            })
            ->with('wallet:id,user_id,balance_minor')
            ->orderByRaw('CASE WHEN email LIKE ? THEN 0 WHEN name LIKE ? THEN 1 ELSE 2 END', [$prefix, $prefix])
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'email', 'is_active']);

        return response()->json(['data' => $rows->map(fn (User $u) => [
            'name' => $u->name,
            'email' => $u->email,
            'active' => (bool) $u->is_active,
            'balance' => Money::inr((int) ($u->wallet?->balance_minor ?? 0)),
        ])->values()])->header('Cache-Control', 'no-store');
    }

    /** The client's request was paid: add what really arrived, once. */
    public function approve(Request $request, TopupRequest $topup): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('wallet.approve'), 403);
        $data = $this->validateFunds($request);

        try {
            $credited = DB::transaction(function () use ($request, $topup, $data) {
                $locked = TopupRequest::whereKey($topup->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'pending') {
                    return false;
                }
                $this->wallets->addFunds($locked->user, $data['amount_minor'], $data['method'], $data['transaction_id'], $request->user(), null, ['topup_request_id' => $locked->id]);
                $locked->update(['status' => 'credited', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
                    'method' => $data['method'], 'transaction_id' => $data['transaction_id'], 'credited_minor' => $data['amount_minor']]);

                return true;
            });
        } catch (PaymentReferenceUsedException $e) {
            return back()->withErrors(['transaction_id' => $e->getMessage()]);
        }

        Audit::log($credited ? 'wallet.topup_credited' : 'wallet.topup_duplicate_blocked', $topup);

        return back()->with($credited ? 'success' : 'error', $credited ? 'Funds added and wallet invoice sent.' : 'This request was already processed.');
    }

    /** Add money that arrived by UPI or bank transfer without a request from the client. */
    public function addFunds(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('wallet.approve'), 403);
        $data = $this->validateFunds($request, ['email' => ['required', 'email', Rule::exists('users', 'email')->where('role', User::ROLE_CUSTOMER)]]);
        $customer = User::where('email', $data['email'])->where('role', User::ROLE_CUSTOMER)->firstOrFail();

        try {
            $tx = $this->wallets->addFunds($customer, $data['amount_minor'], $data['method'], $data['transaction_id'], $request->user());
        } catch (PaymentReferenceUsedException $e) {
            return back()->withErrors(['transaction_id' => $e->getMessage()])->withInput();
        }

        return back()->with('success', Money::inr($data['amount_minor'])." added to {$customer->email}. New balance: ".Money::inr((int) $tx->balance_after_minor).'.');
    }

    private function validateFunds(Request $request, array $extra = []): array
    {
        $data = $request->validate($extra + [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:1000000'],
            'method' => ['required', Rule::in(array_keys(PaymentReference::METHODS))],
            'transaction_id' => ['required', 'string', 'min:4', 'max:120'],
        ], ['transaction_id.required' => 'The transaction ID / UTR is required.']);

        return $data + ['amount_minor' => (int) round($data['amount'] * 100)];
    }

    public function reject(Request $request, TopupRequest $topup): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('wallet.approve'), 403);
        $data = $request->validate(['review_note' => ['required', 'string', 'max:250']]);

        $updated = TopupRequest::whereKey($topup->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['review_note']]);
        Audit::log('wallet.topup_rejected', $topup);

        return back()->with($updated ? 'success' : 'error', $updated ? 'Request rejected.' : 'This request was already processed.');
    }

    /** Correction of a balance. The reason and a transaction ID are mandatory; everything is audit-logged. */
    public function adjust(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('wallet.create'), 403);
        $data = $request->validate([
            'email' => ['required', 'email', Rule::exists('users', 'email')->where('role', User::ROLE_CUSTOMER)],
            'type' => ['required', 'in:credit,debit'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
            'transaction_id' => ['required', 'string', 'min:4', 'max:120'],
        ]);

        $customer = User::where('email', $data['email'])->where('role', User::ROLE_CUSTOMER)->firstOrFail();
        $amount = (int) round($data['amount'] * 100);

        try {
            $tx = $this->wallets->adjust($customer, $data['type'], $amount, $data['transaction_id'], $data['reason'], $request->user());
        } catch (PaymentReferenceUsedException $e) {
            return back()->withErrors(['transaction_id' => $e->getMessage()])->withInput();
        } catch (InsufficientFundsException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        Audit::log('wallet.adjustment', $tx, ['type' => $data['type'], 'amount_minor' => $amount, 'customer' => $customer->id, 'reason' => $data['reason'], 'transaction_id' => $tx->transaction_id]);

        return back()->with('success', 'Adjustment recorded. New balance: '.Money::inr((int) $tx->balance_after_minor).'.');
    }
}
