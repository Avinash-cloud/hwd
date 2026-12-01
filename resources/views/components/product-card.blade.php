@props(['product', 'variant' => null])

@php
    if ($variant && ! $product->active_variant) {
        $product = $product->withVariant($variant);
    }
    $discount = $product->display_discount;
    $imgUrl = $product->image_url;
    $url = $product->display_url;
    $displayName = $product->display_name;
    $displayPrice = $product->display_price;
    $displayComparePrice = $product->display_compare_price;
    $inStock = $product->isDisplayInStock();
    $variantId = $product->active_variant ? $product->active_variant->id : null;
@endphp

<div x-data="productCard({{ $product->id }}, {{ $variantId ? $variantId : 'null' }})"
     class="product-card group relative bg-white border border-amber-200/70 hover:border-[#D97706]/70 rounded-2xl overflow-hidden shadow-xs hover:shadow-xl transition-all duration-300 flex flex-col justify-between">
    
    <!-- Top Image Container -->
    <div class="relative w-full aspect-square bg-[#FFFDF7] overflow-hidden">
        <a href="{{ $url }}" class="block w-full h-full">
            <img src="{{ $imgUrl }}"
                 alt="{{ $displayName }}"
                 loading="lazy"
                 onerror="this.onerror=null; this.src='data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 400 400\' fill=\'%23fffbeb\'><rect width=\'400\' height=\'400\' fill=\'%23fef3c7\'/><circle cx=\'200\' cy=\'200\' r=\'80\' fill=\'%23d97706\' opacity=\'0.15\'/><path d=\'M200 130 C185 170 160 200 160 230 C160 262 178 285 200 285 C222 285 240 262 240 230 C240 200 215 170 200 130 Z\' fill=\'%23d97706\'/><text x=\'50%25\' y=\'80%25\' dominant-baseline=\'middle\' text-anchor=\'middle\' font-size=\'16\' fill=\'%23b45309\' font-family=\'sans-serif\' font-weight=\'bold\'>Haridwar Bliss</text></svg>';"
                 class="w-full h-full object-cover object-center group-hover:scale-105 transition-transform duration-500">
        </a>

        <!-- Discount / Offer Badge (Top Left) -->
        <div class="absolute top-2.5 left-2.5 flex flex-col gap-1 z-10 pointer-events-none">
            @if (! $inStock)
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-extrabold bg-rose-700 text-white shadow-xs">
                    Out of Stock
                </span>
            @elseif ($discount)
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-extrabold bg-[#881337] text-white shadow-xs">
                    {{ $discount }}% OFF
                </span>
            @elseif ($product->badge)
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-extrabold bg-[#D97706] text-white shadow-xs">
                    {{ $product->badge }}
                </span>
            @endif

            @if ($product->is_gangajal)
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[9px] font-extrabold bg-[#0369A1] text-white shadow-xs">
                    <span class="w-1.5 h-1.5 rounded-full bg-sky-200"></span>
                    <span>Haridwar Certified</span>
                </span>
            @endif
        </div>

        <!-- Bestseller / Rating Flag (Top Right) -->
        @if ($product->is_bestseller)
            <div class="absolute top-2.5 right-2.5 z-10 pointer-events-none">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold bg-amber-100 text-amber-900 border border-amber-300 shadow-xs">
                    <svg class="w-2.5 h-2.5 fill-current text-amber-600" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                    <span>Bestseller</span>
                </span>
            </div>
        @endif
    </div>

    <!-- Product Info Container -->
    <div class="p-3.5 sm:p-4 flex-1 flex flex-col justify-between">
        <div>
            <!-- Category & Rating -->
            <div class="flex items-center justify-between gap-1 text-[11px] mb-1">
                <span class="font-bold text-[#D97706] uppercase tracking-wider text-[10px] truncate">
                    {{ $product->category->name ?? 'Sacred Item' }}
                </span>

                <!-- Rating -->
                <div class="inline-flex items-center gap-1 text-slate-600 font-semibold text-[11px] shrink-0">
                    <svg class="w-3 h-3 fill-current text-amber-500" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                    <span>{{ number_format($product->rating ?? 4.8, 1) }}</span>
                    @if ($product->reviews_count)
                        <span class="text-slate-400 text-[10px]">({{ $product->reviews_count }})</span>
                    @endif
                </div>
            </div>

            <!-- Title -->
            <h3 class="font-serif italic font-bold text-xs sm:text-sm text-[#881337] leading-snug line-clamp-2 mb-1">
                <a href="{{ $url }}" class="text-[#881337] group-hover:text-[#D97706] hover:text-[#D97706] transition block">
                    {{ $displayName }}
                </a>
            </h3>

            <!-- Volume / Sourcing Badge if available -->
            @if ($product->active_variant)
                <span class="inline-block text-[11px] text-amber-900/80 mb-2 font-medium">
                    {{ $product->active_variant->volume_ml ? $product->active_variant->volume_ml . ' ml' : $product->active_variant->name }}
                </span>
            @elseif ($product->volume_ml)
                <span class="inline-block text-[11px] text-amber-900/80 mb-2 font-medium">
                    {{ $product->volume_ml }} ml Hermetic Bottle
                </span>
            @endif
        </div>

        @if ($product->is_gangajal)
            <!-- Devotee Member Benefit Callout on Gangajal Cards -->
            <div class="my-1.5 py-1 px-2 rounded-lg bg-gradient-to-r from-amber-50 via-sky-50 to-amber-50 border border-amber-200/70 flex items-center justify-between text-[10px] sm:text-[11px]">
                <span class="text-[#881337] font-extrabold flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                    <span>5-Yr Member:</span>
                </span>
                <span class="font-bold text-[#881337] bg-white/90 border border-amber-300 px-1.5 py-0.5 rounded shadow-2xs">
                    Monthly Auto-Order
                </span>
            </div>
        @endif

        <!-- Price & Quick Add Button Row (99Pandit Style) -->
        <div class="pt-2.5 border-t border-amber-100 mt-1 flex items-center justify-between gap-1.5">
            @if ($inStock)
                <!-- Price Display -->
                <div class="flex flex-col min-w-0">
                    <div class="flex items-baseline gap-1 sm:gap-1.5 flex-wrap">
                        <span class="font-extrabold text-sm sm:text-base text-[#881337] whitespace-nowrap">
                            ₹{{ number_format($displayPrice, 0) }}
                        </span>
                        @if ($displayComparePrice && $displayComparePrice > $displayPrice)
                            <del class="text-[11px] sm:text-xs text-slate-400 whitespace-nowrap">
                                ₹{{ number_format($displayComparePrice, 0) }}
                            </del>
                        @endif
                    </div>
                    @if ($discount)
                        <span class="text-[10px] font-bold text-emerald-700 leading-none whitespace-nowrap">
                            Save {{ $discount }}%
                        </span>
                    @endif
                </div>

                <!-- Quick Add to Cart Button -->
                <button type="button"
                        @click="addToCart()"
                        :disabled="adding"
                        class="shrink-0 inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3 sm:py-2 bg-[#881337] hover:bg-[#9F1239] text-white border border-[#881337] rounded-xl text-xs font-bold transition shadow-xs disabled:opacity-50 whitespace-nowrap">
                    <template x-if="!adding">
                        <span class="inline-flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                            </svg>
                            <span>Add</span>
                        </span>
                    </template>
                    <template x-if="adding">
                        <svg class="animate-spin h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </template>
                </button>
            @else
                <!-- Out of Stock: No price shown on whole app, disabled CTA -->
                <div class="flex flex-col min-w-0">
                    <span class="font-extrabold text-xs text-rose-600 uppercase tracking-wide">
                        Out of Stock
                    </span>
                </div>
                <button type="button"
                        disabled
                        class="shrink-0 px-2.5 py-1.5 sm:px-3 sm:py-2 bg-slate-100 text-slate-400 border border-slate-200 rounded-xl text-[11px] font-bold cursor-not-allowed whitespace-nowrap">
                    Out of Stock
                </button>
            @endif
        </div>
    </div>
</div>

<script>
if (typeof window.productCard === 'undefined') {
    window.productCard = function(productId, variantId = null) {
        return {
            adding: false,
            addToCart() {
                this.adding = true;
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

                fetch('{{ route('cart.add') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ product_id: productId, variant_id: variantId, quantity: 1 })
                })
                .then(res => {
                    if (res.status === 401 || res.status === 403) {
                        return res.json().then(data => {
                            window.location.href = data.redirect || '{{ route('login') }}';
                        });
                    }
                    return res.json();
                })
                .then(data => {
                    this.adding = false;
                    if (data && data.success) {
                        if (data.meta_event && window.HaridwarMeta) {
                            window.HaridwarMeta.trackServerPrepared(data.meta_event);
                        }
                        if (data.google_event && window.HaridwarGoogle) {
                            window.HaridwarGoogle.trackServerPrepared(data.google_event);
                        }
                        window.dispatchEvent(new CustomEvent('cart-updated'));
                        window.dispatchEvent(new CustomEvent('open-cart-drawer'));
                    }
                })
                .catch(() => {
                    this.adding = false;
                });
            }
        };
    };
}
</script>
