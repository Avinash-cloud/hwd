<?php

namespace App\Http\Controllers;

use App\Models\SiteSetting;
use App\Models\WaterCollectionLead;
use App\Models\WaterCollectionPackage;
use App\Services\Google\GoogleEcommerceHelper;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaAttributionService;
use App\Services\Meta\MetaEventDispatcher;
use App\Services\Meta\MetaProductCatalogHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WaterCollectionController extends Controller
{
    public function __construct(
        protected MetaEventDispatcher $metaDispatcher,
        protected MetaProductCatalogHelper $catalogHelper,
        protected MetaAttributionService $metaAttribution,
        protected GoogleEventDispatcher $googleDispatcher
    ) {}

    /**
     * Display the Kumbh Water Collection lead generation landing page.
     */
    public function index(Request $request): View
    {
        if (WaterCollectionPackage::hasTable()) {
            WaterCollectionPackage::seedDefaultPackagesIfEmpty();
            $packages = WaterCollectionPackage::active()->get();
        } else {
            $packages = collect();
        }

        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');
        $supportEmail = SiteSetting::get('support_email', 'sales@haridwarbliss.com');

        $this->metaDispatcher->dispatchDual(
            eventName: 'ViewContent',
            customData: [
                'content_type' => 'product_group',
                'content_ids' => $packages->map(fn (WaterCollectionPackage $p): string => $this->catalogHelper->waterPackageContentId($p->id))->values()->all(),
                'content_name' => 'Haridwar Kumbh 2027 Ganga Jal Collection Service',
                'content_category' => 'Ganga Jal Collection',
                'currency' => MetaProductCatalogHelper::CURRENCY,
            ],
            request: $request,
            user: $request->user()
        );

        if ($packages->isNotEmpty()) {
            $this->googleDispatcher->dispatchBrowser(
                eventName: 'view_item_list',
                params: [
                    'item_list_id' => 'water_collection',
                    'item_list_name' => 'Haridwar Kumbh 2027 Ganga Jal Collection Service',
                    'items' => $packages->values()->map(fn (WaterCollectionPackage $p, int $idx): array => [
                        'item_id' => $this->catalogHelper->waterPackageContentId($p->id),
                        'item_name' => $p->name,
                        'item_brand' => GoogleEcommerceHelper::BRAND,
                        'item_category' => 'Ganga Jal Collection',
                        'price' => round((float) $p->price, 2),
                        'quantity' => 1,
                        'index' => $idx,
                    ])->all(),
                ],
                request: $request,
                user: $request->user()
            );
        }

        return view('pages.water-collection', compact('packages', 'supportPhone', 'supportEmail'));
    }

    /**
     * Store a new Kumbh water collection lead submission without online payment collection.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'min:7', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'delivery_address' => ['required', 'string', 'max:500'],
            'delivery_city' => ['nullable', 'string', 'max:100'],
            'delivery_state' => ['nullable', 'string', 'max:100'],
            'delivery_pincode' => ['nullable', 'string', 'max:20'],
            'hotel_or_dharamshala' => ['required', 'string', 'max:255'],
            'pickup_room_or_landmark' => ['nullable', 'string', 'max:255'],
            'package_id' => ['required', 'exists:water_collection_packages,id'],
            'quantity_count' => ['required', 'integer', 'min:1', 'max:100'],
            'pickup_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $package = WaterCollectionPackage::findOrFail($validated['package_id']);
        $quantityCount = (int) $validated['quantity_count'];
        $unitPrice = (float) $package->price;
        $totalPrice = $unitPrice * $quantityCount;

        $totalLitres = ((float) $package->quantity_litres) * $quantityCount;
        $waterQuantityString = $totalLitres.' '.($package->unit ?: 'Litres').' ('.$quantityCount.'x '.$package->name.')';

        $leadNumber = WaterCollectionLead::generateLeadNumber();
        $attributionFields = $this->metaAttribution->getDbAttributionFields($request, $request->user());

        $lead = WaterCollectionLead::create([
            'lead_number' => $leadNumber,
            'name' => trim($validated['name']),
            'mobile' => trim($validated['mobile']),
            'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
            'delivery_address' => trim($validated['delivery_address']),
            'delivery_city' => ! empty($validated['delivery_city']) ? trim($validated['delivery_city']) : null,
            'delivery_state' => ! empty($validated['delivery_state']) ? trim($validated['delivery_state']) : null,
            'delivery_pincode' => ! empty($validated['delivery_pincode']) ? trim($validated['delivery_pincode']) : null,
            'hotel_or_dharamshala' => trim($validated['hotel_or_dharamshala']),
            'pickup_room_or_landmark' => ! empty($validated['pickup_room_or_landmark']) ? trim($validated['pickup_room_or_landmark']) : null,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'water_quantity' => $waterQuantityString,
            'quantity_count' => $quantityCount,
            'unit_price' => $unitPrice,
            'total_price' => $totalPrice,
            'payment_method' => 'inquiry',
            'payment_status' => 'unpaid',
            'razorpay_payment_id' => null,
            'razorpay_order_id' => null,
            'razorpay_signature' => null,
            'pickup_date' => ! empty($validated['pickup_date']) ? $validated['pickup_date'] : null,
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            'status' => 'pending',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            ...$attributionFields,
        ]);

        $isJsonRequest = $request->expectsJson() || $request->ajax() || $request->is('api/*');

        $this->metaDispatcher->trackWaterCollection(
            lead: $lead,
            trackPurchase: false,
            request: $request,
            flashToBrowser: ! $isJsonRequest
        );

        $this->googleDispatcher->trackWaterCollection(
            lead: $lead,
            trackPurchase: false,
            request: $request,
            flashToBrowser: ! $isJsonRequest,
            serverOnly: $isJsonRequest
        );

        if ($isJsonRequest) {
            return response()->json([
                'success' => true,
                'message' => 'Haridwar Kumbh 2027 Ganga Jal collection request submitted successfully!',
                'lead_number' => $lead->lead_number,
                'redirect_url' => route('water-collection.confirmed', ['lead_number' => $lead->lead_number]),
            ], 201);
        }

        return redirect()->route('water-collection.confirmed', ['lead_number' => $lead->lead_number])
            ->with('success', 'Jai Gange! Your Haridwar Kumbh 2027 Ganga Jal collection request has been registered.');
    }

    /**
     * Show lead confirmation page.
     */
    public function confirmed(string $lead_number): View
    {
        $lead = WaterCollectionLead::with('package')->where('lead_number', $lead_number)->firstOrFail();
        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');

        return view('pages.water-collection-confirmed', compact('lead', 'supportPhone'));
    }
}
