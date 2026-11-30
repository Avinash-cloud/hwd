<?php

namespace App\Services\Meta;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;

class MetaProductCatalogHelper
{
    public const CURRENCY = 'INR';

    public const MEMBERSHIP_CONTENT_ID = 'HB-MEM-5YR';

    /**
     * Canonical Meta Catalog / Pixel content ID for a product or variant.
     */
    public function productContentId(Product|int $product, ProductVariant|int|null $variant = null): string
    {
        if ($variant !== null) {
            $variantId = $variant instanceof ProductVariant ? $variant->id : $variant;

            return 'HB-VAR-'.$variantId;
        }

        $productId = $product instanceof Product ? $product->id : $product;

        return 'HB-PROD-'.$productId;
    }

    public function productGroupId(Product|int $product): string
    {
        $productId = $product instanceof Product ? $product->id : $product;

        return 'HB-PROD-'.$productId;
    }

    public function waterPackageContentId(int $packageId): string
    {
        return 'HB-WATER-'.$packageId;
    }

    public function pujaPackageContentId(float $amount): string
    {
        return 'HB-PUJA-'.(int) round($amount);
    }

    /**
     * Build ViewContent custom_data for a product detail page.
     *
     * @return array<string, mixed>
     */
    public function buildProductViewData(Product $product, ?ProductVariant $variant = null): array
    {
        $inStock = $variant
            ? ($variant->is_active && $variant->stock > 0)
            : $product->isInStock();

        $price = $variant ? (float) $variant->price : (float) $product->price;
        $name = $variant ? "{$product->name} ({$variant->name})" : $product->name;

        $data = [
            'content_type' => 'product',
            'content_ids' => [$this->productContentId($product, $variant)],
            'content_name' => $name,
            'content_category' => $product->category?->name ?? 'Sacred Items',
            'currency' => self::CURRENCY,
            'contents' => [
                [
                    'id' => $this->productContentId($product, $variant),
                    'quantity' => 1,
                    'item_price' => $inStock ? round($price, 2) : 0.0,
                ],
            ],
        ];

        if ($inStock) {
            $data['value'] = round($price, 2);
        }

        return $data;
    }

    /**
     * Build Meta ecommerce payload from CartService::getDetails() output.
     *
     * @param  array<string, mixed>  $cartDetails
     * @return array<string, mixed>
     */
    public function buildCartData(array $cartDetails): array
    {
        $contentIds = [];
        $contents = [];
        $numItems = 0;

        foreach ($cartDetails['items'] ?? [] as $item) {
            $productId = (int) ($item['product_id'] ?? ($item['product']->id ?? 0));
            $variantId = ! empty($item['variant_id']) ? (int) $item['variant_id'] : null;
            if ($productId <= 0) {
                continue;
            }

            $cid = $this->productContentId($productId, $variantId);
            $qty = (int) ($item['quantity'] ?? 1);
            $unitPrice = round((float) ($item['unit_price'] ?? 0), 2);

            $contentIds[] = $cid;
            $contents[] = [
                'id' => $cid,
                'quantity' => $qty,
                'item_price' => $unitPrice,
            ];
            $numItems += $qty;
        }

        $data = [
            'content_type' => 'product',
            'content_ids' => array_values(array_unique($contentIds)),
            'contents' => $contents,
            'num_items' => $numItems,
            'value' => round((float) ($cartDetails['total'] ?? 0), 2),
            'currency' => self::CURRENCY,
        ];

        if (! empty($cartDetails['coupon_code'])) {
            $data['coupon'] = (string) $cartDetails['coupon_code'];
        }

        return $data;
    }

    /**
     * Build Meta Purchase custom_data from an Order model.
     *
     * @return array<string, mixed>
     */
    public function buildOrderData(Order $order): array
    {
        $order->loadMissing('items');

        $contentIds = [];
        $contents = [];
        $numItems = 0;

        foreach ($order->items as $item) {
            $cid = $item->product_id
                ? $this->productContentId((int) $item->product_id, $item->variant_id ? (int) $item->variant_id : null)
                : ('HB-ITEM-'.$item->id);

            $qty = (int) $item->quantity;
            $price = round((float) $item->unit_price, 2);

            $contentIds[] = $cid;
            $contents[] = [
                'id' => $cid,
                'quantity' => $qty,
                'item_price' => $price,
            ];
            $numItems += $qty;
        }

        $data = [
            'content_type' => 'product',
            'content_ids' => array_values(array_unique($contentIds)),
            'contents' => $contents,
            'num_items' => $numItems,
            'value' => round((float) $order->total_amount, 2),
            'currency' => self::CURRENCY,
            'order_id' => $order->order_number,
            'payment_method' => $order->payment_method,
        ];

        if (! empty($order->coupon_code)) {
            $data['coupon'] = (string) $order->coupon_code;
        }

        return $data;
    }
}
