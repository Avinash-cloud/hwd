<?php

namespace App\Services\Google;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Meta\MetaProductCatalogHelper;

class GoogleEcommerceHelper
{
    public const CURRENCY = 'INR';

    public const BRAND = 'Haridwar Bliss';

    public function __construct(
        protected MetaProductCatalogHelper $catalogHelper
    ) {}

    /**
     * Build a GA4 ecommerce item payload for a product/variant.
     *
     * @return array<string, mixed>
     */
    public function productItem(
        Product $product,
        ?ProductVariant $variant = null,
        int $quantity = 1,
        ?float $overridePrice = null,
        ?int $index = null
    ): array {
        $inStock = $variant
            ? ($variant->is_active && $variant->stock > 0)
            : $product->isInStock();

        $unitPrice = $overridePrice !== null
            ? $overridePrice
            : ($inStock ? (float) ($variant ? $variant->price : $product->price) : 0.0);

        $item = [
            'item_id' => $this->catalogHelper->productContentId($product, $variant),
            'item_name' => $product->name,
            'item_brand' => self::BRAND,
            'item_category' => $product->category?->name ?? 'Sacred Items',
            'price' => round($unitPrice, 2),
            'quantity' => max(1, $quantity),
        ];

        if ($variant) {
            $item['item_variant'] = $variant->name;
        }

        if ($index !== null) {
            $item['index'] = $index;
        }

        return $item;
    }

    /**
     * Build GA4 `view_item` parameters for a product detail page.
     *
     * @return array<string, mixed>
     */
    public function buildProductViewData(Product $product, ?ProductVariant $variant = null): array
    {
        $item = $this->productItem($product, $variant, 1);

        return [
            'currency' => self::CURRENCY,
            'value' => $item['price'],
            'items' => [$item],
        ];
    }

    /**
     * Build GA4 `view_item_list` parameters for product catalogs/collections.
     *
     * @param  iterable<int, Product>  $products
     * @return array<string, mixed>
     */
    public function buildProductListData(iterable $products, string $listName, string $listId): array
    {
        $items = [];
        $index = 0;

        foreach ($products as $product) {
            $variant = $product->active_variant ?? null;
            $overridePrice = isset($product->display_price) ? (float) $product->display_price : null;
            $items[] = $this->productItem($product, $variant, 1, $overridePrice, $index);
            $index++;
        }

        return [
            'item_list_id' => $listId,
            'item_list_name' => $listName,
            'items' => $items,
        ];
    }

    /**
     * Build GA4 `view_cart` / `begin_checkout` / `add_payment_info` parameters from CartService::getDetails().
     *
     * @param  array<string, mixed>  $cartDetails
     * @return array<string, mixed>
     */
    public function buildCartData(array $cartDetails): array
    {
        $items = [];
        $index = 0;

        foreach ($cartDetails['items'] ?? [] as $item) {
            $product = $item['product'] ?? null;
            $productId = (int) ($item['product_id'] ?? ($product->id ?? 0));
            $variantId = ! empty($item['variant_id']) ? (int) $item['variant_id'] : null;

            if ($productId <= 0) {
                continue;
            }

            $itemEntry = [
                'item_id' => $this->catalogHelper->productContentId($productId, $variantId),
                'item_name' => (string) ($item['product_name'] ?? $product?->name ?? 'Sacred Offering'),
                'item_brand' => self::BRAND,
                'item_category' => $product?->category?->name ?? 'Sacred Items',
                'price' => round((float) ($item['unit_price'] ?? 0), 2),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'index' => $index,
            ];

            if (! empty($item['variant_name'])) {
                $itemEntry['item_variant'] = (string) $item['variant_name'];
            }

            $items[] = $itemEntry;
            $index++;
        }

        $data = [
            'currency' => self::CURRENCY,
            'value' => round((float) ($cartDetails['total'] ?? 0), 2),
            'items' => $items,
        ];

        if (! empty($cartDetails['coupon_code'])) {
            $data['coupon'] = (string) $cartDetails['coupon_code'];
        }

        return $data;
    }

    /**
     * Build GA4 `purchase` parameters from an Order model.
     *
     * @return array<string, mixed>
     */
    public function buildOrderData(Order $order): array
    {
        $order->loadMissing('items.product.category');

        $items = [];
        $index = 0;

        foreach ($order->items as $item) {
            $cid = $item->product_id
                ? $this->catalogHelper->productContentId((int) $item->product_id, $item->variant_id ? (int) $item->variant_id : null)
                : ('HB-ITEM-'.$item->id);

            $entry = [
                'item_id' => $cid,
                'item_name' => (string) $item->product_name,
                'item_brand' => self::BRAND,
                'item_category' => $item->product?->category?->name ?? 'Sacred Items',
                'price' => round((float) $item->unit_price, 2),
                'quantity' => max(1, (int) $item->quantity),
                'index' => $index,
            ];

            if (! empty($item->variant_name)) {
                $entry['item_variant'] = (string) $item->variant_name;
            }

            $items[] = $entry;
            $index++;
        }

        $data = [
            'transaction_id' => $order->order_number,
            'currency' => self::CURRENCY,
            'value' => round((float) $order->total_amount, 2),
            'tax' => round((float) ($order->total_gst_amount ?? 0), 2),
            'shipping' => round((float) ($order->shipping_amount ?? 0), 2),
            'payment_type' => $order->payment_method,
            'items' => $items,
        ];

        if (! empty($order->coupon_code)) {
            $data['coupon'] = (string) $order->coupon_code;
        }

        return $data;
    }

    /**
     * Build Google Ads Enhanced Conversions `user_data` payload with SHA-256 hashed PII.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function buildEnhancedUserData(array $raw): array
    {
        $userData = [];

        if (! empty($raw['email']) && is_string($raw['email'])) {
            $email = mb_strtolower(trim($raw['email']));
            if (str_contains($email, '@')) {
                $userData['sha256_email_address'] = hash('sha256', $email);
            }
        }

        if (! empty($raw['phone']) && is_string($raw['phone'])) {
            $digits = preg_replace('/\D+/', '', $raw['phone']) ?? '';
            $digits = ltrim($digits, '0');
            if ($digits !== '') {
                if (strlen($digits) === 10) {
                    $digits = '91'.$digits;
                }
                if (strlen($digits) >= 7) {
                    $userData['sha256_phone_number'] = hash('sha256', '+'.$digits);
                }
            }
        }

        $address = [];
        $firstName = $raw['first_name'] ?? null;
        $lastName = $raw['last_name'] ?? null;

        if (empty($firstName) && empty($lastName) && ! empty($raw['full_name']) && is_string($raw['full_name'])) {
            $parts = preg_split('/\s+/', trim($raw['full_name'])) ?: [];
            $firstName = $parts[0] ?? null;
            if (count($parts) > 1) {
                $lastName = implode(' ', array_slice($parts, 1));
            }
        }

        if (! empty($firstName) && is_string($firstName)) {
            $address['sha256_first_name'] = hash('sha256', mb_strtolower(trim($firstName)));
        }
        if (! empty($lastName) && is_string($lastName)) {
            $address['sha256_last_name'] = hash('sha256', mb_strtolower(trim($lastName)));
        }
        if (! empty($raw['city']) && is_string($raw['city'])) {
            $address['city'] = trim($raw['city']);
        }
        if (! empty($raw['state']) && is_string($raw['state'])) {
            $address['region'] = trim($raw['state']);
        }
        if (! empty($raw['postal_code']) && is_string($raw['postal_code'])) {
            $address['postal_code'] = trim($raw['postal_code']);
        }
        if (! empty($raw['country']) && is_string($raw['country'])) {
            $country = strtoupper(trim($raw['country']));
            $address['country'] = $country === 'INDIA' ? 'IN' : substr($country, 0, 2);
        }

        if (! empty($address)) {
            $userData['address'] = $address;
        }

        return $userData;
    }
}
