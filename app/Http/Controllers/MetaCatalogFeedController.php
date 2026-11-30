<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Meta\MetaProductCatalogHelper;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MetaCatalogFeedController extends Controller
{
    public function __construct(
        protected MetaProductCatalogHelper $catalogHelper
    ) {}

    /**
     * Output an RSS 2.0 / Meta Commerce Manager compatible XML product catalog feed.
     */
    public function index(): Response
    {
        $xml = Cache::remember('meta_catalog_xml_feed_v1', 1800, function (): string {
            $products = Product::with(['category', 'activeVariants'])
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            $itemsXml = '';

            foreach ($products as $product) {
                $variants = $product->activeVariants;
                $description = trim(strip_tags((string) ($product->short_description ?: $product->description ?: $product->name)));
                $description = Str::limit($description, 4500);
                $categoryName = $product->category?->name ?? 'Sacred Pooja Essentials';

                if ($variants->isNotEmpty()) {
                    $groupId = $this->catalogHelper->productGroupId($product);

                    foreach ($variants as $variant) {
                        $contentId = $this->catalogHelper->productContentId($product, $variant);
                        $title = Str::limit("{$product->name} ({$variant->name})", 150);
                        $url = route('products.show', $product->slug).'?variant='.$variant->id;
                        $availability = $variant->stock > 0 ? 'in stock' : 'out of stock';
                        $price = number_format((float) $variant->price, 2, '.', '').' INR';
                        $comparePrice = ($variant->compare_price && (float) $variant->compare_price > (float) $variant->price)
                            ? number_format((float) $variant->compare_price, 2, '.', '').' INR'
                            : null;

                        $itemsXml .= $this->renderItemXml(
                            id: $contentId,
                            itemGroupId: $groupId,
                            title: $title,
                            description: $description,
                            link: $url,
                            imageLink: $product->image_url,
                            availability: $availability,
                            price: $comparePrice ?? $price,
                            salePrice: $comparePrice ? $price : null,
                            productType: $categoryName
                        );
                    }

                    continue;
                }

                $contentId = $this->catalogHelper->productContentId($product);
                $availability = $product->stock > 0 ? 'in stock' : 'out of stock';
                $price = number_format((float) $product->price, 2, '.', '').' INR';
                $comparePrice = ($product->compare_price && (float) $product->compare_price > (float) $product->price)
                    ? number_format((float) $product->compare_price, 2, '.', '').' INR'
                    : null;

                $itemsXml .= $this->renderItemXml(
                    id: $contentId,
                    itemGroupId: null,
                    title: Str::limit($product->name, 150),
                    description: $description,
                    link: route('products.show', $product->slug),
                    imageLink: $product->image_url,
                    availability: $availability,
                    price: $comparePrice ?? $price,
                    salePrice: $comparePrice ? $price : null,
                    productType: $categoryName
                );
            }

            $storeTitle = $this->escapeXml((string) config('app.name', 'Haridwar Bliss'));
            $storeUrl = $this->escapeXml(url('/'));

            return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss xmlns:g="http://base.google.com/ns/1.0" version="2.0">
  <channel>
    <title>{$storeTitle} Sacred Catalog</title>
    <link>{$storeUrl}</link>
    <description>Authentic Haridwar Gangajal &amp; Vedic Pooja Essentials Catalog for Meta Commerce Manager</description>
{$itemsXml}  </channel>
</rss>
XML;
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    protected function renderItemXml(
        string $id,
        ?string $itemGroupId,
        string $title,
        string $description,
        string $link,
        string $imageLink,
        string $availability,
        string $price,
        ?string $salePrice,
        string $productType
    ): string {
        $groupXml = $itemGroupId ? "      <g:item_group_id>{$this->escapeXml($itemGroupId)}</g:item_group_id>\n" : '';
        $saleXml = $salePrice ? "      <g:sale_price>{$this->escapeXml($salePrice)}</g:sale_price>\n" : '';

        return "    <item>\n"
            ."      <g:id>{$this->escapeXml($id)}</g:id>\n"
            .$groupXml
            ."      <g:title>{$this->escapeXml($title)}</g:title>\n"
            ."      <g:description>{$this->escapeXml($description)}</g:description>\n"
            ."      <g:link>{$this->escapeXml($link)}</g:link>\n"
            ."      <g:image_link>{$this->escapeXml($imageLink)}</g:image_link>\n"
            ."      <g:brand>Blu Bliss</g:brand>\n"
            ."      <g:condition>new</g:condition>\n"
            ."      <g:availability>{$this->escapeXml($availability)}</g:availability>\n"
            ."      <g:price>{$this->escapeXml($price)}</g:price>\n"
            .$saleXml
            ."      <g:product_type>{$this->escapeXml($productType)}</g:product_type>\n"
            ."    </item>\n";
    }

    protected function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
