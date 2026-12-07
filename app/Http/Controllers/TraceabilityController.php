<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Order;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaEventDispatcher;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TraceabilityController extends Controller
{
    public function __construct(
        protected QrCodeService $qrCodeService,
        protected MetaEventDispatcher $metaDispatcher,
        protected GoogleEventDispatcher $googleDispatcher
    ) {}

    /**
     * Public verification endpoint when scanning order bottle QR code.
     */
    public function verify(string $token, Request $request): View
    {
        // Try finding by QR token first, or by batch number
        $order = Order::with(['batch', 'items.product', 'user'])
            ->where('qr_token', $token)
            ->first();

        $batch = null;

        if ($order && $order->batch) {
            $batch = $order->batch;
        } else {
            // Check if token is a batch number directly
            $batch = Batch::where('batch_number', $token)->first();
        }

        if (! $batch && ! $order) {
            abort(404, 'Sacred batch or order verification record not found.');
        }

        $verificationUrl = route('verify.batch', $token);
        $qrSvg = $this->qrCodeService->renderSvg($verificationUrl);

        $this->metaDispatcher->dispatchDual(
            eventName: 'BatchVerification',
            customData: [
                'batch_number' => $batch?->batch_number,
                'order_number' => $order?->order_number,
            ],
            request: $request,
            user: $request->user(),
            trackable: $order ?? $batch,
            isCustom: true
        );

        $this->googleDispatcher->dispatchBrowser(
            eventName: 'batch_verification',
            params: [
                'batch_number' => $batch?->batch_number,
                'order_number' => $order?->order_number,
            ],
            request: $request,
            user: $request->user()
        );

        return view('traceability.verify', compact('order', 'batch', 'token', 'qrSvg', 'verificationUrl'));
    }
}
