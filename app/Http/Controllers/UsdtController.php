<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\UsdtRequest;
use App\Services\OrderException;
use App\Services\Usdt\UsdtService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class UsdtController extends Controller
{
    public function __construct(private UsdtService $usdt) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'network' => ['required', 'in:'.implode(',', array_keys(config('usdt.networks')))],
            'order' => ['nullable', 'integer'],
            'amount' => ['required_without:order', 'nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:1000000'],
        ]);
        $order = null;
        if (isset($data['order'])) {
            $order = Order::find($data['order']) ?? abort(404);
            $this->authorize('view', $order); // someone else's order: 404
        }

        try {
            $payment = $this->usdt->open($request->user(), $data['network'], $order, $order ? 0 : (int) round($data['amount'] * 100));
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('dashboard.usdt.show', $payment);
    }

    public function show(UsdtRequest $usdt): View
    {
        $this->authorize('view', $usdt);

        return view('dashboard.usdt', ['payment' => $usdt->load('order'), 'qr' => $this->qr($usdt->address)]);
    }

    /** Asked by the open page every 15 seconds. */
    public function status(UsdtRequest $usdt): JsonResponse
    {
        $this->authorize('view', $usdt);
        $this->usdt->watch($usdt);
        $usdt->refresh();

        return response()->json(['status' => $usdt->status, 'open' => $usdt->status === 'waiting' && $usdt->expires_at->isFuture()])->header('Cache-Control', 'no-store');
    }

    public function sent(Request $request, UsdtRequest $usdt): RedirectResponse
    {
        $this->authorize('view', $usdt);
        $data = $request->validate(['transaction_id' => ['nullable', 'string', 'regex:/^(0x)?[0-9a-fA-F]{64}$/']], ['transaction_id.regex' => 'A transaction ID has 64 letters and digits. You can also leave it empty.']);
        $this->usdt->markSent($usdt, $data['transaction_id'] ?? null);

        return redirect()->route('dashboard.usdt.show', $usdt);
    }

    private function qr(string $text): ?string
    {
        try {
            $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString($text);

            return 'data:image/svg+xml;base64,'.base64_encode($svg);
        } catch (Throwable) {
            return null; // a missing PHP extension: the address and its copy button are still there
        }
    }
}
