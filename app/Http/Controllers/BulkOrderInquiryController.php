<?php

namespace App\Http\Controllers;

use App\Models\BulkOrderInquiry;
use App\Models\Product;
use App\Services\Google\GoogleConfigService;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaAttributionService;
use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class BulkOrderInquiryController extends Controller
{
    public function __construct(
        protected MetaEventDispatcher $metaDispatcher,
        protected MetaAttributionService $metaAttribution,
        protected MetaConfigService $metaConfig,
        protected GoogleEventDispatcher $googleDispatcher,
        protected GoogleConfigService $googleConfig
    ) {}

    /**
     * Store a new bulk order inquiry.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'min:7', 'max:25'],
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'message' => ['nullable', 'string', 'max:3000'],
        ]);

        $product = Product::find($validated['product_id']);
        $attributionFields = Arr::only(
            $this->metaAttribution->getDbAttributionFields($request, $request->user()),
            ['meta_fbp', 'meta_fbc', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'landing_page']
        );

        $inquiry = BulkOrderInquiry::create([
            'product_id' => $product?->id,
            'product_name' => $product ? $product->name : 'N/A',
            'name' => trim($validated['name']),
            'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
            'phone' => trim($validated['phone']),
            'quantity' => (int) $validated['quantity'],
            'address' => ! empty($validated['address']) ? trim($validated['address']) : null,
            'city' => ! empty($validated['city']) ? trim($validated['city']) : null,
            'state' => ! empty($validated['state']) ? trim($validated['state']) : null,
            'pincode' => ! empty($validated['pincode']) ? trim($validated['pincode']) : null,
            'message' => ! empty($validated['message']) ? trim($validated['message']) : null,
            'status' => 'pending',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            ...$attributionFields,
        ]);

        $metaEvent = $this->metaDispatcher->trackBulkInquiry($inquiry, $request);
        $googleEvent = $this->googleDispatcher->trackBulkInquiry($inquiry, $request);

        if ($request->expectsJson() || $request->ajax() || $request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'Thank you for your bulk inquiry! Our team will contact you shortly on WhatsApp / Phone with customized wholesale pricing.',
                'inquiry_id' => $inquiry->id,
                'meta_event' => $this->metaConfig->shouldTrackStorefrontUser($request->user(), $request) ? $metaEvent : null,
                'google_event' => $this->googleConfig->shouldTrackStorefrontUser($request->user(), $request) ? $googleEvent : null,
            ], 201);
        }

        return back()->with('success', 'Thank you for your bulk inquiry! Our team will contact you shortly.');
    }
}
