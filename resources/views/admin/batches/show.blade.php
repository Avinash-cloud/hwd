<x-admin-layout title="Batch #{{ $batch->batch_number }}">
    <x-slot name="header">Batch #{{ $batch->batch_number }}</x-slot>

    <!-- Header & Quick Actions -->
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <a href="{{ route('admin.batches.index') }}" class="text-xs text-slate-500 hover:text-slate-800 transition inline-flex items-center gap-1 font-medium mb-1">
                ← Back to Batches
            </a>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl font-semibold text-slate-900 font-mono">Batch #{{ $batch->batch_number }}</h1>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border
                    {{ $batch->status === 'ready' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : '' }}
                    {{ $batch->status === 'dispatched' ? 'bg-sky-50 text-sky-700 border-sky-200' : '' }}
                    {{ $batch->status === 'archived' ? 'bg-slate-100 text-slate-600 border-slate-200' : '' }}">
                    {{ $batch->status_label }}
                </span>
                @if ($isActiveCheckoutBatch)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                        ★ Active Auto-Checkout Batch
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-0.5">{{ $batch->sourcing_ghat }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <a href="{{ route('admin.batches.edit', $batch) }}"
               class="px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg shadow-xs transition">
                Edit Batch
            </a>
            <a href="{{ route('admin.batches.create', ['clone' => $batch->id]) }}"
               class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-medium rounded-lg transition">
                Clone Batch
            </a>
            <a href="{{ route('admin.batches.printQrLabel', $batch) }}"
               target="_blank"
               class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-medium rounded-lg transition">
                Print QR Label ↗
            </a>
            <a href="{{ route('verify.batch', $batch->batch_number) }}"
               target="_blank"
               class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg transition">
                Public Verify ↗
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start text-xs text-slate-700">
        <!-- Left 8 Cols: Provenance, Media, Products, Orders -->
        <div class="lg:col-span-8 space-y-6">
            <!-- Provenance & Lab Assay Card -->
            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs space-y-5">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-900">Provenance, Ceremony & Lab Assay</h2>
                    <span class="text-[11px] font-mono text-slate-400">ID #{{ $batch->id }}</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                    <div>
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 block">Holy Sourcing Ghat</span>
                        <span class="font-semibold text-slate-900 mt-0.5 block">{{ $batch->sourcing_ghat }}</span>
                    </div>
                    <div>
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 block">Collection Date</span>
                        <span class="font-semibold text-slate-900 mt-0.5 block">{{ $batch->collection_date?->format('d M Y') }}</span>
                    </div>
                    <div>
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 block">Packaging / Seal Date</span>
                        <span class="font-semibold text-slate-900 mt-0.5 block">{{ $batch->packaging_date?->format('d M Y') }}</span>
                    </div>
                </div>

                @if ($batch->description)
                    <div>
                        <span class="font-semibold text-slate-800 block mb-1">Ganga Aarti & Ceremony Description</span>
                        <p class="p-3.5 rounded-lg bg-amber-50/40 border border-amber-200/60 text-slate-700 leading-relaxed whitespace-pre-line">{{ $batch->description }}</p>
                    </div>
                @endif

                @if ($batch->purity_notes)
                    <div>
                        <span class="font-semibold text-slate-800 block mb-1">Lab Testing & Purity Assay Notes</span>
                        <p class="p-3.5 rounded-lg bg-sky-50/50 border border-sky-200/70 text-slate-700 leading-relaxed whitespace-pre-line">{{ $batch->purity_notes }}</p>
                    </div>
                @endif

                <!-- Media & Attachments -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                    <div class="p-3.5 rounded-xl border border-slate-200 space-y-2">
                        <span class="font-semibold text-slate-800 block">Lab Purity Certificate</span>
                        @if ($batch->lab_certificate_url)
                            @if ($batch->is_lab_certificate_image)
                                <a href="{{ $batch->lab_certificate_url }}" target="_blank" class="block rounded-lg overflow-hidden border border-slate-200 bg-slate-50 h-32">
                                    <img src="{{ $batch->lab_certificate_url }}" alt="Lab Certificate" class="w-full h-full object-cover">
                                </a>
                            @endif
                            <a href="{{ $batch->lab_certificate_url }}"
                               target="_blank"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 font-medium transition">
                                <span>View / Download Certificate ↗</span>
                            </a>
                            <span class="block text-[10px] font-mono text-slate-400 truncate">{{ $batch->lab_certificate_path }}</span>
                        @else
                            <p class="text-slate-400 italic">No lab certificate attached. <a href="{{ route('admin.batches.edit', $batch) }}" class="text-amber-700 hover:underline not-italic">Upload one</a></p>
                        @endif
                    </div>

                    <div class="p-3.5 rounded-xl border border-slate-200 space-y-2">
                        @php
                            $allImages = $batch->all_image_urls;
                        @endphp
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-800">Ghat Photo{{ count($allImages) > 1 ? 's' : '' }} & Aarti Video</span>
                            @if (count($allImages) > 1)
                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">{{ count($allImages) }} photos</span>
                            @endif
                        </div>
                        @if (! empty($allImages))
                            <div class="grid {{ count($allImages) > 1 ? 'grid-cols-2' : 'grid-cols-1' }} gap-2">
                                @foreach ($allImages as $photoIndex => $photoUrl)
                                    <a href="{{ $photoUrl }}" target="_blank" class="block rounded-lg overflow-hidden border border-slate-200 bg-slate-50 {{ count($allImages) > 1 ? 'h-24' : 'h-32' }}">
                                        <img src="{{ $photoUrl }}" alt="Ghat photo {{ $photoIndex + 1 }} for {{ $batch->batch_number }}" class="w-full h-full object-cover">
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <p class="text-slate-400 italic">No ghat photo uploaded.</p>
                        @endif

                        @if ($batch->video_url)
                            <a href="{{ $batch->video_url }}"
                               target="_blank"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                <span>Watch Aarti Video ↗</span>
                            </a>
                        @else
                            <span class="block text-slate-400 italic">No video URL set.</span>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Linked Products Card -->
            <div id="linked-products" class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Linked Products ({{ $batch->products_count }})</h2>
                        <p class="text-[11px] text-slate-500">Products displaying this batch's traceability credentials.</p>
                    </div>
                </div>

                @if ($products->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-[10px] tracking-wider">
                                    <th class="py-2 px-3">Product</th>
                                    <th class="py-2 px-3">Category</th>
                                    <th class="py-2 px-3 text-center">Stock</th>
                                    <th class="py-2 px-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($products as $product)
                                    <tr>
                                        <td class="py-2.5 px-3">
                                            <div class="flex items-center gap-2.5">
                                                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0">
                                                <div>
                                                    <a href="{{ route('admin.products.edit', $product) }}" class="font-medium text-slate-900 hover:text-amber-700 hover:underline">
                                                        {{ $product->name }}
                                                    </a>
                                                    @if ($product->sku)
                                                        <span class="block text-[10px] font-mono text-slate-400">{{ $product->sku }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-600">{{ $product->category?->name ?? '—' }}</td>
                                        <td class="py-2.5 px-3 text-center font-mono">{{ $product->stock }}</td>
                                        <td class="py-2.5 px-3 text-right space-x-2 whitespace-nowrap">
                                            <a href="{{ route('admin.products.edit', $product) }}" class="text-amber-700 hover:text-amber-800 font-medium">Edit</a>
                                            <form method="POST" action="{{ route('admin.batches.unlinkProduct', [$batch, $product]) }}" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:text-rose-700 font-medium">Unlink</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-slate-400 italic">No products are currently linked to this batch.</p>
                @endif

                @if ($availableProducts->isNotEmpty())
                    <form method="POST"
                          action="{{ route('admin.batches.assignProducts', $batch) }}"
                          class="pt-4 border-t border-slate-100 space-y-3"
                          x-data="{ prodSearch: '' }">
                        @csrf
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-800">Assign Products to Batch</span>
                            <input type="text"
                                   x-model="prodSearch"
                                   placeholder="Filter products..."
                                   class="w-48 px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-lg text-[11px] focus:bg-white focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        </div>
                        @error('product_ids')
                            <p class="text-[11px] text-rose-600">{{ $message }}</p>
                        @enderror
                        <div class="max-h-44 overflow-y-auto border border-slate-200 rounded-lg p-2.5 space-y-1.5 bg-slate-50/50">
                            @foreach ($availableProducts as $ap)
                                <label x-show="!prodSearch || '{{ strtolower(addslashes($ap->name.' '.($ap->sku ?? ''))) }}'.includes(prodSearch.toLowerCase())"
                                       class="flex items-center justify-between gap-2 p-1.5 rounded hover:bg-white cursor-pointer">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input type="checkbox" name="product_ids[]" value="{{ $ap->id }}" class="rounded text-amber-600 border-slate-300 focus:ring-amber-500">
                                        <span class="truncate font-medium text-slate-800">{{ $ap->name }}</span>
                                        @if ($ap->is_gangajal)
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-sky-50 text-sky-700 border border-sky-200 shrink-0">Gangajal</span>
                                        @endif
                                    </div>
                                    <span class="text-[10px] font-mono text-slate-400 shrink-0">
                                        {{ $ap->batch_id ? 'Reassign' : 'Unlinked' }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <button type="submit" class="px-3.5 py-1.5 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg transition">
                            Link Selected Products
                        </button>
                    </form>
                @endif
            </div>

            <!-- Linked Orders Card -->
            <div id="linked-orders" class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Linked Customer Orders ({{ $batch->orders_count }})</h2>
                        <p class="text-[11px] text-slate-500">Orders referencing this batch on packing slips, invoices, and bottle QR scans.</p>
                    </div>
                </div>

                @if ($orders->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-[10px] tracking-wider">
                                    <th class="py-2 px-3">Order #</th>
                                    <th class="py-2 px-3">Devotee</th>
                                    <th class="py-2 px-3">Status</th>
                                    <th class="py-2 px-3">Placed</th>
                                    <th class="py-2 px-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($orders as $order)
                                    <tr>
                                        <td class="py-2.5 px-3 font-mono font-bold text-slate-900">
                                            <a href="{{ route('admin.orders.show', $order) }}" class="hover:text-amber-700 hover:underline">
                                                {{ $order->order_number }}
                                            </a>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-700">{{ $order->customer_name }}</td>
                                        <td class="py-2.5 px-3">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-100 text-slate-700 border border-slate-200">
                                                {{ $order->order_status }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-500">{{ $order->created_at?->format('d M Y') }}</td>
                                        <td class="py-2.5 px-3 text-right space-x-2 whitespace-nowrap">
                                            <a href="{{ route('admin.orders.show', $order) }}" class="text-amber-700 hover:text-amber-800 font-medium">Fulfill</a>
                                            <form method="POST" action="{{ route('admin.batches.unlinkOrder', [$batch, $order]) }}" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:text-rose-700 font-medium">Unlink</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($orders->hasPages())
                        <div class="pt-3 border-t border-slate-100">
                            {{ $orders->links() }}
                        </div>
                    @endif
                @else
                    <p class="text-slate-400 italic">No orders are currently assigned to this batch.</p>
                @endif

                @if ($availableOrders->isNotEmpty())
                    <form method="POST"
                          action="{{ route('admin.batches.assignOrders', $batch) }}"
                          class="pt-4 border-t border-slate-100 space-y-3"
                          x-data="{ orderSearch: '' }">
                        @csrf
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-800">Assign Orders to Batch</span>
                            <input type="text"
                                   x-model="orderSearch"
                                   placeholder="Filter orders..."
                                   class="w-48 px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-lg text-[11px] focus:bg-white focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        </div>
                        @error('order_ids')
                            <p class="text-[11px] text-rose-600">{{ $message }}</p>
                        @enderror
                        <div class="max-h-44 overflow-y-auto border border-slate-200 rounded-lg p-2.5 space-y-1.5 bg-slate-50/50">
                            @foreach ($availableOrders as $ao)
                                <label x-show="!orderSearch || '{{ strtolower(addslashes($ao->order_number.' '.$ao->customer_name)) }}'.includes(orderSearch.toLowerCase())"
                                       class="flex items-center justify-between gap-2 p-1.5 rounded hover:bg-white cursor-pointer">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input type="checkbox" name="order_ids[]" value="{{ $ao->id }}" class="rounded text-amber-600 border-slate-300 focus:ring-amber-500">
                                        <span class="font-mono font-semibold text-slate-900">{{ $ao->order_number }}</span>
                                        <span class="text-slate-600 truncate">{{ $ao->customer_name }}</span>
                                    </div>
                                    <span class="text-[10px] font-mono text-slate-400 shrink-0 uppercase">
                                        {{ $ao->order_status }} · {{ $ao->batch_id ? 'Reassign' : 'Unbatched' }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="flex items-center gap-2 cursor-pointer text-[11px] text-slate-600">
                                <input type="checkbox" name="mark_batched" value="1" class="rounded text-amber-600 border-slate-300 focus:ring-amber-500">
                                <span>Also update selected new/confirmed orders to <strong class="text-slate-800">Batched</strong> (syncs inventory)</span>
                            </label>
                            <button type="submit" class="px-3.5 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg transition">
                                Assign Selected Orders
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <!-- Right 4 Cols: Status Switcher, QR Label, Audit Info -->
        <div class="lg:col-span-4 space-y-6">
            <!-- Quick Status Card -->
            <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-xs space-y-4">
                <h2 class="text-sm font-semibold text-slate-900 pb-2 border-b border-slate-100">Batch Lifecycle Status</h2>

                <form method="POST" action="{{ route('admin.batches.status', $batch) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label for="quick_status" class="block font-medium text-slate-700 mb-1">Current Status</label>
                        <select id="quick_status"
                                name="status"
                                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 font-medium focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" {{ $batch->status === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="w-full py-2 px-4 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg transition">
                        Update Status
                    </button>
                </form>

                <div class="p-3 rounded-lg text-[11px] {{ $isActiveCheckoutBatch ? 'bg-amber-50 border border-amber-200 text-amber-900' : 'bg-slate-50 border border-slate-200 text-slate-600' }}">
                    @if ($isActiveCheckoutBatch)
                        <strong>Active Default Batch:</strong> New storefront & monthly subscription orders automatically receive this batch.
                    @else
                        To make this the automatic checkout batch, set status to <strong>Ready</strong> with the most recent collection date.
                    @endif
                </div>
            </div>

            <!-- QR Code & Label Printing Card -->
            <div class="bg-white border border-slate-200 rounded-xl p-5 text-center space-y-3.5 shadow-xs"
                 x-data="{ copied: false, copyUrl() { navigator.clipboard.writeText(@js($verificationUrl)); this.copied = true; setTimeout(() => this.copied = false, 2000); } }">
                <div class="text-[11px] uppercase font-semibold text-slate-500 tracking-wider">Public Traceability QR Code</div>

                <div class="p-3 bg-white rounded-xl w-40 h-40 mx-auto border border-slate-200 flex items-center justify-center">
                    <img src="{!! $qrSvg !!}" alt="QR Code for {{ $batch->batch_number }}" class="w-full h-full object-contain">
                </div>

                <div class="p-2 rounded-lg bg-slate-50 border border-slate-200 text-[10px] font-mono text-slate-600 break-all">
                    {{ $verificationUrl }}
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <button type="button"
                            @click="copyUrl()"
                            class="py-2 px-3 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-medium rounded-lg transition text-xs">
                        <span x-show="!copied">Copy Link</span>
                        <span x-show="copied" x-cloak class="text-emerald-700 font-semibold">Copied!</span>
                    </button>
                    <a href="{{ route('admin.batches.downloadQr', $batch) }}"
                       class="py-2 px-3 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-medium rounded-lg transition text-xs">
                        Download SVG
                    </a>
                </div>

                <a href="{{ route('admin.batches.printQrLabel', $batch) }}"
                   target="_blank"
                   class="block w-full py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg text-center text-xs transition shadow-xs">
                    Print QR Bottle Label ↗
                </a>

                <a href="{{ $verificationUrl }}"
                   target="_blank"
                   class="block w-full py-2 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg text-center text-xs transition">
                    Open Public Verify Page ↗
                </a>
            </div>

            <!-- Audit & Delete Card -->
            <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-xs space-y-3 text-[11px] text-slate-500">
                <span class="font-semibold text-slate-800 text-xs block">Batch Audit Info</span>
                <div class="flex justify-between">
                    <span>Created:</span>
                    <span class="text-slate-800 font-medium">{{ $batch->created_at?->format('d M Y, h:i A') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Last Updated:</span>
                    <span class="text-slate-800 font-medium">{{ $batch->updated_at?->format('d M Y, h:i A') }}</span>
                </div>

                <div class="pt-3 border-t border-slate-100 space-y-2">
                    <form method="POST" action="{{ route('admin.batches.destroy', $batch) }}" onsubmit="return confirm('Move batch #{{ addslashes($batch->batch_number) }} to Trash? You can restore it anytime.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full py-2 px-3 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-medium transition">
                            Move Batch to Trash
                        </button>
                    </form>
                    @if ($batch->orders_count > 0 || $batch->products_count > 0)
                        <p class="text-[11px] text-slate-400 leading-relaxed">
                            {{ $batch->orders_count }} order(s) and {{ $batch->products_count }} product(s) remain preserved if moved to Trash and can be restored anytime.
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
