<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TopupRequest;
use App\Models\Wallet;
use App\Services\Provisioning\RecipeRegistry;
use App\Support\SubscriptionStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function overview(Request $request): View
    {
        $user = $request->user();

        return view('dashboard.overview', [
            'orderCount' => $user->orders()->count(),
            'serviceCount' => $user->services()->count(),
            'invoiceCount' => $user->invoices()->count(),
            'wallet' => $user->wallet ?? new Wallet(['balance_minor' => 0, 'currency' => 'INR']),
            'upcoming' => Subscription::forCustomer($user)->with('service', 'plan')
                ->whereIn('status', SubscriptionStatus::OPEN_STATES)->whereNotNull('next_due_at')
                ->where('next_due_at', '<=', now()->addDays(30))->orderBy('next_due_at')->limit(5)->get(),
            'unpaidCount' => $user->invoices()->where('type', 'invoice')->where('status', 'unpaid')->count(),
            'recentServices' => $user->services()->with('plan.category')->latest()->limit(4)->get(),
            'openTickets' => Ticket::where('user_id', $user->id)->where('status', '!=', 'closed')->count(),
        ]);
    }

    public function orders(Request $request): View
    {
        return view('dashboard.orders', ['orders' => $request->user()->orders()->latest()->paginate(15)]);
    }

    /** Status tabs on "My services": key => [label, service statuses]. */
    public const SERVICE_FILTERS = [
        'active' => ['Active', ['active']],
        'setup' => ['Setting up', ['pending_provisioning', 'provisioning', 'failed']],
        'suspended' => ['Suspended', ['suspended']],
        'ended' => ['Ended', ['cancelled', 'terminated', 'expired']],
    ];

    /**
     * "My services": search (name, product, plan, address, IP or #id), status tabs with counts and 20 per page, so a
     * customer with many services gets a fast page. Everything shown per row is eager-loaded (no query per row).
     */
    public function services(Request $request): View
    {
        $user = $request->user();
        $status = array_key_exists((string) $request->query('status'), self::SERVICE_FILTERS) ? (string) $request->query('status') : 'all';
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 100));

        $byStatus = $user->services()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $counts = ['all' => (int) $byStatus->sum()];
        foreach (self::SERVICE_FILTERS as $key => [, $statuses]) {
            $counts[$key] = (int) $byStatus->only($statuses)->sum();
        }

        $query = $user->services()
            ->with('plan.resourceProfile', 'order', 'server:id,ip_address', 'subscription.invoices', 'latestLiveDeployment')
            ->when($status !== 'all', fn ($w) => $w->whereIn('status', self::SERVICE_FILTERS[$status][1]));

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $id = preg_match('/^#?(\d{1,10})$/', $q, $m) ? (int) $m[1] : null;
            $kinds = collect(config('provisioning.recipes'))->filter(fn ($r) => stripos($r['label'] ?? '', $q) !== false)->keys()->all();
            $query->where(function ($w) use ($like, $id, $kinds) {
                $w->where('label', 'like', $like)
                    ->orWhere('custom_domain', 'like', $like)
                    ->orWhere('config->assigned_domain', 'like', $like)
                    ->orWhereHas('plan', fn ($p) => $p->where('name', 'like', $like))
                    ->orWhereHas('server', fn ($s) => $s->where('ip_address', 'like', $like));
                if ($kinds) {
                    $w->orWhereIn('kind', $kinds);
                }
                if ($id) {
                    $w->orWhere('id', $id);
                }
            });
        }

        return view('dashboard.services', [
            'services' => $query->latest('id')->paginate(20)->withQueryString(),
            'registry' => app(RecipeRegistry::class),
            'filters' => self::SERVICE_FILTERS,
            'counts' => $counts,
            'status' => $status,
            'q' => $q,
        ]);
    }

    public function wallet(Request $request): View
    {
        $wallet = $request->user()->wallet;
        $q = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 160)) : '';

        return view('dashboard.wallet', [
            'wallet' => $wallet ?? new Wallet(['balance_minor' => 0, 'currency' => 'INR']),
            'transactions' => $wallet?->transactions()->reorder()->latest('id')->search($q)->paginate(15)->withQueryString(),
            'q' => $q,
            'topups' => TopupRequest::where('user_id', $request->user()->id)->latest()->limit(10)->get(),
        ]);
    }

    /** Gateway payment attempts and wallet payments for the signed-in customer's own orders only. */
    public function payments(Request $request): View
    {
        $userId = $request->user()->id;

        return view('dashboard.payments', [
            'attempts' => PaymentAttempt::with('order:id,number,user_id')
                ->whereHas('order', fn ($q) => $q->where('user_id', $userId))->latest('id')->paginate(20),
            'walletPayments' => Order::where('user_id', $userId)->where('payment_method', 'wallet')->latest('id')->limit(20)->get(['id', 'number', 'wallet_applied_minor', 'paid_at', 'created_at']),
        ]);
    }

    public function invoices(Request $request): View
    {
        return view('dashboard.invoices', ['invoices' => $request->user()->invoices()->latest()->paginate(15)]);
    }
}
