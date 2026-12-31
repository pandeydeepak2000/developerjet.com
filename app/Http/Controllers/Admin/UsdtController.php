<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UsdtRequest;
use App\Models\UsdtScan;
use App\Models\UsdtTransfer;
use App\Services\OrderException;
use App\Services\Usdt\UsdtService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UsdtController extends Controller
{
    public function __construct(private UsdtService $usdt) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('payments.view'), 403);
        $q = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 100)) : '';
        $like = '%'.addcslashes($q, '%_\\').'%';

        return view('admin.usdt.index', [
            'q' => $q,
            'on' => $this->usdt->networks(),
            'scans' => UsdtScan::orderBy('network')->get(),
            'review' => UsdtTransfer::with('request.user')->where('status', 'review')->latest('id')->paginate(20, ['*'], 'review'),
            'choices' => UsdtRequest::with('user:id,email')->where('created_at', '>', now()->subDays(30))->latest('id')->limit(200)->get()->groupBy('network'),
            'requests' => UsdtRequest::with('user:id,email', 'order:id,number', 'transfers')
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('client_tx', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $like))
                    ->orWhereHas('transfers', fn ($t) => $t->where('tx_hash', 'like', $like))
                    ->when(preg_match('/^U-?0*(\d{1,10})$/i', $q, $m), fn ($x) => $x->orWhere('id', (int) $m[1]))))
                ->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Credits what really arrived to the chosen client. */
    public function approve(Request $request, UsdtTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('payments.approve'), 403);
        $data = $request->validate(['request_id' => ['required', 'integer', 'exists:usdt_requests,id']], ['request_id.required' => 'Choose the request this transfer belongs to.']);

        try {
            $done = $this->usdt->approve($transfer, UsdtRequest::findOrFail($data['request_id']), $request->user());
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', Money::inr((int) $done->credited_minor).' credited ('.$done->request->credited_to.').');
    }

    public function reject(Request $request, UsdtTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('payments.approve'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);

        try {
            $this->usdt->reject($transfer, $data['reason'], $request->user());
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Transfer rejected. Nothing was credited.');
    }
}
