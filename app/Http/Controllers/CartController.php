<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Services\CartService;
use App\Services\Google\GoogleConfigService;
use App\Services\Google\GoogleEcommerceHelper;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use App\Services\Meta\MetaProductCatalogHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(
        protected CartService $cartService,
        protected MetaEventDispatcher $metaDispatcher,
        protected MetaProductCatalogHelper $catalogHelper,
        protected MetaConfigService $metaConfig,
        protected GoogleEventDispatcher $googleDispatcher,
        protected GoogleEcommerceHelper $googleEcommerce,
        protected GoogleConfigService $googleConfig
    ) {}

    /**
     * View shopping cart.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $cartDetails = $this->cartService->getDetails($user);
        $membershipFee = SiteSetting::get('membership_fee', '500');

        if (! empty($cartDetails['items'])) {
            $this->metaDispatcher->dispatchDual(
                eventName: 'ViewCart',
                customData: $this->catalogHelper->buildCartData($cartDetails),
                request: $request,
                user: $user,
                isCustom: true
            );
            $this->googleDispatcher->dispatchBrowser(
                eventName: 'view_cart',
                params: $this->googleEcommerce->buildCartData($cartDetails),
                request: $request,
                user: $user
            );
        }

        return view('cart.index', compact('cartDetails', 'user', 'membershipFee'));
    }

    /**
     * Get live cart details for slide-over cart drawer.
     */
    public function apiDetails(Request $request): JsonResponse
    {
        $user = $request->user();
        $cartDetails = $this->cartService->getDetails($user);

        return response()->json([
            'cart' => $cartDetails,
            'is_member' => (bool) ($user && ($user->hasActiveMembership() || $user->is_admin)),
            'guest_checkout_enabled' => SiteSetting::get('guest_checkout_enabled', '0') === '1',
        ]);
    }

    /**
     * Add product to cart with strict membership validation and optional size variant.
     */
    public function add(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $guestCheckoutEnabled = SiteSetting::get('guest_checkout_enabled', '0') === '1';

        // Access Control (bypassable when guest checkout is enabled by admin)
        if (! $user && ! $guestCheckoutEnabled) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'auth_required' => true,
                    'redirect' => route('login'),
                    'message' => 'Please sign in to order sacred products.',
                ], 401);
            }

            return redirect()->route('login')->with(
                'warning',
                'Please sign in to order sacred products. If you are a new devotee, you may also join our 5-Year Membership.'
            );
        }

        if ($user && ! $user->hasActiveMembership() && ! $user->is_admin && ! $guestCheckoutEnabled) {
            $membershipFeeFormatted = number_format((float) SiteSetting::get('membership_fee', 500));
            $validityYears = (int) SiteSetting::get('membership_validity_years', 5);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'membership_required' => true,
                    'redirect' => route('membership.join'),
                    'message' => "Ordering is reserved for {$validityYears}-Year Blu Bliss members (₹{$membershipFeeFormatted} for {$validityYears} years).",
                ], 403);
            }

            return redirect()->route('membership.join')->with(
                'warning',
                "Ordering sacred Gangajal and pooja essentials is reserved exclusively for Blu Bliss members. Please activate your {$validityYears}-Year Membership for ₹{$membershipFeeFormatted} to proceed."
            );
        }

        $request->validate([
            'product_id' => 'required|exists:products,id',
            'variant_id' => 'nullable|exists:product_variants,id',
            'quantity' => 'nullable|integer|min:1|max:50',
        ]);

        $productId = (int) $request->input('product_id');
        $variantId = $request->filled('variant_id') ? (int) $request->input('variant_id') : null;
        $quantity = (int) $request->input('quantity', 1);

        $product = Product::findOrFail($productId);

        if (! $product->is_active) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'This product is currently unavailable.'], 422);
            }

            return back()->with('error', 'This product is currently unavailable.');
        }

        $variantName = null;
        $selectedVariant = null;
        if ($variantId) {
            $variant = ProductVariant::where('product_id', $productId)->find($variantId);
            if (! $variant || ! $variant->is_active || $variant->stock <= 0) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => 'The selected size is currently out of stock.'], 422);
                }

                return back()->with('error', 'The selected size is currently out of stock.');
            }
            $variantName = $variant->name;
            $selectedVariant = $variant;
        } elseif (! $product->isInStock()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'This sacred product is currently out of stock.'], 422);
            }

            return back()->with('error', 'This sacred product is currently out of stock.');
        }

        $this->cartService->add($productId, $quantity, $variantId);

        $productLabel = $variantName ? "{$product->name} ({$variantName})" : $product->name;

        $baseUnitPrice = $selectedVariant ? (float) $selectedVariant->price : (float) $product->price;
        $memberPrice = $selectedVariant ? $selectedVariant->member_price : $product->member_price;
        $isActiveMember = (bool) ($user && ($user->hasActiveMembership() || $user->is_admin));
        $effectiveUnitPrice = ($isActiveMember && $memberPrice !== null && (float) $memberPrice > 0 && (float) $memberPrice < $baseUnitPrice)
            ? (float) $memberPrice
            : $baseUnitPrice;
        $contentId = $this->catalogHelper->productContentId($product, $selectedVariant);

        $addToCartData = [
            'content_type' => 'product',
            'content_ids' => [$contentId],
            'content_name' => $productLabel,
            'content_category' => $product->category?->name ?? 'Sacred Items',
            'contents' => [
                [
                    'id' => $contentId,
                    'quantity' => $quantity,
                    'item_price' => round($effectiveUnitPrice, 2),
                ],
            ],
            'num_items' => $quantity,
            'value' => round($effectiveUnitPrice * $quantity, 2),
            'currency' => MetaProductCatalogHelper::CURRENCY,
        ];

        $isAjax = $request->expectsJson() || $request->ajax();
        $metaEvent = $this->metaDispatcher->dispatchDual(
            eventName: 'AddToCart',
            customData: $addToCartData,
            request: $request,
            user: $user,
            trackable: $product,
            flashToBrowser: ! $isAjax,
            skipBrowser: $isAjax
        );

        $googleItem = $this->googleEcommerce->productItem($product, $selectedVariant, $quantity, $effectiveUnitPrice);
        $googleEvent = $this->googleDispatcher->dispatchBrowser(
            eventName: 'add_to_cart',
            params: [
                'currency' => GoogleEcommerceHelper::CURRENCY,
                'value' => round($effectiveUnitPrice * $quantity, 2),
                'items' => [$googleItem],
            ],
            request: $request,
            user: $user,
            flashToBrowser: ! $isAjax,
            adsKey: 'add_to_cart',
            skipBrowser: $isAjax
        );

        if ($isAjax) {
            return response()->json([
                'success' => true,
                'message' => "{$productLabel} added to your cart.",
                'cart' => $this->cartService->getDetails($user),
                'meta_event' => $this->metaConfig->shouldTrackStorefrontUser($user, $request) ? $metaEvent : null,
                'google_event' => $this->googleConfig->shouldTrackStorefrontUser($user, $request) ? $googleEvent : null,
            ]);
        }

        return redirect()->route('cart.index')->with(
            'success',
            "{$productLabel} has been added to your sacred cart."
        );
    }

    /**
     * Update item quantity.
     */
    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'product_id' => 'nullable',
            'item_key' => 'nullable|string',
            'quantity' => 'required|integer|min:0|max:50',
        ]);

        $key = $request->input('item_key') ?? $request->input('product_id');
        $this->cartService->update((string) $key, (int) $request->input('quantity'));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'cart' => $this->cartService->getDetails($request->user()),
            ]);
        }

        return redirect()->route('cart.index')->with('success', 'Cart updated successfully.');
    }

    /**
     * Remove item from cart.
     */
    public function remove(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'product_id' => 'nullable',
            'item_key' => 'nullable|string',
        ]);

        $key = $request->input('item_key') ?? $request->input('product_id');
        $this->cartService->remove((string) $key);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'cart' => $this->cartService->getDetails($request->user()),
            ]);
        }

        return redirect()->route('cart.index')->with('success', 'Item removed from sacred cart.');
    }

    /**
     * Apply promotional coupon code.
     */
    public function applyCoupon(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'coupon_code' => 'required|string|max:50',
        ]);

        $result = $this->cartService->applyCoupon($request->input('coupon_code'), $request->user());
        $cartDetails = $this->cartService->getDetails($request->user());
        $isAjax = $request->expectsJson() || $request->ajax();
        $metaEvent = null;
        $googleEvent = null;

        if ($result['success']) {
            $couponData = $this->catalogHelper->buildCartData($cartDetails);
            $metaEvent = $this->metaDispatcher->dispatchDual(
                eventName: 'ApplyCoupon',
                customData: $couponData,
                request: $request,
                user: $request->user(),
                flashToBrowser: ! $isAjax,
                isCustom: true,
                skipBrowser: $isAjax
            );
            $googleEvent = $this->googleDispatcher->dispatchBrowser(
                eventName: 'apply_coupon',
                params: $this->googleEcommerce->buildCartData($cartDetails),
                request: $request,
                user: $request->user(),
                flashToBrowser: ! $isAjax,
                skipBrowser: $isAjax
            );
        }

        if ($isAjax) {
            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'cart' => $cartDetails,
                'meta_event' => ($result['success'] && $this->metaConfig->shouldTrackStorefrontUser($request->user(), $request)) ? $metaEvent : null,
                'google_event' => ($result['success'] && $this->googleConfig->shouldTrackStorefrontUser($request->user(), $request)) ? $googleEvent : null,
            ], $result['success'] ? 200 : 422);
        }

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Remove promotional coupon.
     */
    public function removeCoupon(Request $request): RedirectResponse|JsonResponse
    {
        $this->cartService->removeCoupon();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Coupon removed.',
                'cart' => $this->cartService->getDetails($request->user()),
            ]);
        }

        return back()->with('success', 'Coupon code removed.');
    }
}
