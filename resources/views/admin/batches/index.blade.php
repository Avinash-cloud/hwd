<x-admin-layout title="Batches">
    <x-slot name="header">Batches</x-slot>

    <div x-data="{
        selectedBatches: [],
        allIds: {{ json_encode($batches->pluck('id')->toArray()) }},
        toggleAll() {
            if (this.selectedBatches.length === this.allIds.length) {
                this.selectedBatches = [];
            } else {
                this.selectedBatches = [...this.allIds];
            }
        }
    }" class="space-y-5 mb-8">

        <!-- Page Header & Action -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">Consecrated Batches ({{ $batches->total() }})</h1>
                <p class="text-xs text-slate-500 mt-0.5">Manage holy sourcing provenance, lab certificates, QR labels, and linked products & orders.</p>
            </div>
            <a href="{{ route('admin.batches.create') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium text-xs rounded-lg shadow-xs transition">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Record New Batch</span>
            </a>
        </div>

        <!-- Status Filter Tabs -->
        <div class="flex flex-wrap items-center gap-1.5 border-b border-slate-200 pb-3 text-xs">
            @php
                $sharedParams = array_filter([
                    'search' => request('search'),
                    'certificate' => request('certificate'),
                    'sort' => request('sort'),
                ]);
            @endphp
            <a href="{{ route('admin.batches.index', array_merge($sharedParams, ['status' => 'all'])) }}"
               class="px-3 py-1.5 rounded-lg font-medium transition {{ $currentStatus === 'all' ? 'bg-slate-900 text-white font-semibold' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                All Batches ({{ $counts['all'] }})
            </a>

            <a href="{{ route('admin.batches.index', array_merge($sharedParams, ['status' => 'ready'])) }}"
               class="px-3 py-1.5 rounded-lg font-medium transition flex items-center gap-1.5 {{ $currentStatus === 'ready' ? 'bg-emerald-600 text-white font-semibold shadow-xs' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100 bg-white border border-slate-200' }}">
                <span>Ready</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $currentStatus === 'ready' ? 'bg-white text-emerald-700 font-bold' : 'bg-emerald-100 text-emerald-800 font-bold' }}">
                    {{ $counts['ready'] }}
                </span>
            </a>

            <a href="{{ route('admin.batches.index', array_merge($sharedParams, ['status' => 'dispatched'])) }}"
               class="px-3 py-1.5 rounded-lg font-medium transition flex items-center gap-1.5 {{ $currentStatus === 'dispatched' ? 'bg-sky-600 text-white font-semibold shadow-xs' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100 bg-white border border-slate-200' }}">
                <span>Dispatched</span>
                <span class="text-[11px] {{ $currentStatus === 'dispatched' ? 'text-sky-100' : 'text-slate-400' }}">({{ $counts['dispatched'] }})</span>
            </a>

            <a href="{{ route('admin.batches.index', array_merge($sharedParams, ['status' => 'archived'])) }}"
               class="px-3 py-1.5 rounded-lg font-medium transition flex items-center gap-1.5 {{ $currentStatus === 'archived' ? 'bg-slate-700 text-white font-semibold shadow-xs' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100 bg-white border border-slate-200' }}">
                <span>Archived</span>
                <span class="text-[11px] {{ $currentStatus === 'archived' ? 'text-slate-200' : 'text-slate-400' }}">({{ $counts['archived'] }})</span>
            </a>
        </div>

        <!-- Search & Filter Bar -->
        <div class="bg-white border border-slate-200 rounded-xl p-3.5">
            <form method="GET" action="{{ route('admin.batches.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
                <input type="hidden" name="status" value="{{ $currentStatus }}">

                <div class="lg:col-span-2">
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="Search batch code, ghat, purity notes..."
                           class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 text-xs" />
                </div>

                <div>
                    <select name="certificate" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 text-xs">
                        <option value="">Lab Certificate: All</option>
                        <option value="with" {{ request('certificate') === 'with' ? 'selected' : '' }}>With Lab Certificate</option>
                        <option value="without" {{ request('certificate') === 'without' ? 'selected' : '' }}>Missing Lab Certificate</option>
                    </select>
                </div>

                <div>
                    <select name="sort" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 text-xs">
                        <option value="collection_desc" {{ request('sort', 'collection_desc') === 'collection_desc' ? 'selected' : '' }}>Sort: Latest Collection</option>
                        <option value="collection_asc" {{ request('sort') === 'collection_asc' ? 'selected' : '' }}>Sort: Oldest Collection</option>
                        <option value="packaging_desc" {{ request('sort') === 'packaging_desc' ? 'selected' : '' }}>Sort: Latest Packaging</option>
                        <option value="orders_desc" {{ request('sort') === 'orders_desc' ? 'selected' : '' }}>Sort: Most Orders</option>
                        <option value="batch_number" {{ request('sort') === 'batch_number' ? 'selected' : '' }}>Sort: Batch Code (A-Z)</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 px-3 py-2 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg text-xs transition">
                        Filter
                    </button>
                    @if (request()->hasAny(['search', 'certificate', 'sort']) || $currentStatus !== 'all')
                        <a href="{{ route('admin.batches.index') }}" class="px-2.5 py-2 text-slate-400 hover:text-slate-700 text-xs" title="Reset Filters">
                            ✕
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar -->
        <div x-show="selectedBatches.length > 0"
             x-transition
             x-cloak
             class="p-4 bg-amber-50 border border-amber-300 rounded-xl flex flex-col md:flex-row md:items-center justify-between gap-4 text-xs shadow-xs">
            <div class="flex items-center gap-2 font-bold text-amber-900">
                <span class="w-6 h-6 rounded-full bg-amber-200 text-amber-900 flex items-center justify-center font-mono text-xs"
                      x-text="selectedBatches.length"></span>
                <span>Batch(es) Selected for Bulk Action</span>
            </div>

            <form method="POST" action="{{ route('admin.batches.bulkUpdate') }}" class="flex flex-wrap items-center gap-2.5">
                @csrf
                <template x-for="id in selectedBatches" :key="'b_'+id">
                    <input type="hidden" name="batch_ids[]" :value="id">
                </template>

                <select name="bulk_action" required class="px-3 py-1.5 bg-white border border-amber-300 rounded-lg text-xs text-slate-800 focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                    <option value="">-- Select Bulk Action --</option>
                    <option value="mark_ready">Mark as Ready for Dispensing</option>
                    <option value="mark_dispatched">Mark as Dispatched</option>
                    <option value="mark_archived">Mark as Archived / Depleted</option>
                    <option value="delete">Delete Unlinked Batches</option>
                </select>

                <button type="submit"
                        onclick="return confirm('Apply the selected bulk action to these batches?')"
                        class="px-3.5 py-1.5 bg-amber-700 hover:bg-amber-800 text-white font-medium rounded-lg transition">
                    Apply
                </button>

                <button type="button" @click="selectedBatches = []" class="text-slate-500 hover:text-slate-800 underline text-xs">
                    Clear
                </button>
            </form>
        </div>

        <!-- Batches Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold text-[11px] uppercase tracking-wider">
                            <th class="py-3 px-3 w-10 text-center">
                                <input type="checkbox"
                                       @click="toggleAll()"
                                       :checked="selectedBatches.length === allIds.length && allIds.length > 0"
                                       class="w-4 h-4 text-amber-600 rounded border-slate-300 focus:ring-amber-500">
                            </th>
                            <th class="py-3 px-4">Batch Code & Verification</th>
                            <th class="py-3 px-4">Sourcing Ghat & Notes</th>
                            <th class="py-3 px-4">Dates</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-center">Linked Usage</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($batches as $b)
                            <tr class="hover:bg-slate-50/80 transition-colors {{ $activeCheckoutBatchId === $b->id ? 'bg-amber-50/20' : '' }}">
                                <!-- Checkbox -->
                                <td class="py-3 px-3 text-center">
                                    <input type="checkbox"
                                           :value="{{ $b->id }}"
                                           x-model="selectedBatches"
                                           class="w-4 h-4 text-amber-600 rounded border-slate-300 focus:ring-amber-500">
                                </td>

                                <!-- Batch Code, Photo & Proof -->
                                <td class="py-3 px-4">
                                    <div class="flex items-start gap-2.5">
                                        <div class="w-10 h-10 rounded-lg overflow-hidden bg-slate-100 border border-slate-200 shrink-0 flex items-center justify-center relative">
                                            @if ($b->primary_image_url)
                                                <img src="{{ $b->primary_image_url }}" alt="{{ $b->batch_number }}" class="w-full h-full object-cover">
                                                @if (count($b->all_image_urls) > 1)
                                                    <span class="absolute bottom-0 right-0 px-1 bg-slate-900/80 text-white text-[9px] font-bold rounded-tl">+{{ count($b->all_image_urls) - 1 }}</span>
                                                @endif
                                            @else
                                                <span class="text-sky-600 text-xs font-mono font-bold">QR</span>
                                            @endif
                                        </div>
                                        <div class="min-w-0 space-y-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <a href="{{ route('admin.batches.show', $b) }}" class="font-mono font-semibold text-slate-900 hover:text-amber-700 hover:underline">
                                                    {{ $b->batch_number }}
                                                </a>
                                                @if ($activeCheckoutBatchId === $b->id)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                                                        Auto-Checkout
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                @if ($b->lab_certificate_url)
                                                    <a href="{{ $b->lab_certificate_url }}" target="_blank" class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-medium hover:underline">
                                                        Lab Cert ↗
                                                    </a>
                                                @else
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px]">
                                                        No Cert
                                                    </span>
                                                @endif
                                                @if ($b->video_url)
                                                    <a href="{{ $b->video_url }}" target="_blank" class="inline-flex items-center px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-medium hover:underline">
                                                        Video ↗
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Sourcing Ghat & Purity Notes -->
                                <td class="py-3 px-4 max-w-xs">
                                    <div class="text-slate-800 font-medium">{{ $b->sourcing_ghat }}</div>
                                    @if ($b->purity_notes || $b->description)
                                        <p class="text-[11px] text-slate-500 line-clamp-1 mt-0.5">
                                            {{ $b->purity_notes ?: $b->description }}
                                        </p>
                                    @endif
                                </td>

                                <!-- Dates -->
                                <td class="py-3 px-4 whitespace-nowrap text-slate-600 space-y-0.5">
                                    <div>
                                        <span class="text-slate-400 text-[10px] uppercase font-semibold">Collected:</span>
                                        <span class="font-medium text-slate-800">{{ $b->collection_date?->format('d M Y') }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 text-[10px] uppercase font-semibold">Sealed:</span>
                                        <span>{{ $b->packaging_date?->format('d M Y') }}</span>
                                    </div>
                                </td>

                                <!-- Quick Status Switcher -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <form method="POST" action="{{ route('admin.batches.status', $b) }}">
                                        @csrf
                                        <select name="status"
                                                onchange="this.form.submit()"
                                                aria-label="Status for {{ $b->batch_number }}"
                                                class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border cursor-pointer focus:outline-none focus:ring-1 focus:ring-amber-600
                                                    {{ $b->status === 'ready' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : '' }}
                                                    {{ $b->status === 'dispatched' ? 'bg-sky-50 text-sky-700 border-sky-200' : '' }}
                                                    {{ $b->status === 'archived' ? 'bg-slate-100 text-slate-600 border-slate-200' : '' }}">
                                            @foreach ($statuses as $value => $label)
                                                <option value="{{ $value }}" {{ $b->status === $value ? 'selected' : '' }}>
                                                    {{ ucfirst($value) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>

                                <!-- Linked Usage -->
                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    <div class="flex flex-col items-center gap-0.5 font-mono text-[11px]">
                                        <a href="{{ route('admin.batches.show', $b) }}#linked-orders" class="font-semibold text-slate-900 hover:text-amber-700 hover:underline">
                                            {{ $b->orders_count }} orders
                                        </a>
                                        <a href="{{ route('admin.batches.show', $b) }}#linked-products" class="text-slate-500 hover:text-amber-700 hover:underline">
                                            {{ $b->products_count }} products
                                        </a>
                                    </div>
                                </td>

                                <!-- Actions -->
                                <td class="py-3 px-4 text-right whitespace-nowrap space-x-2.5">
                                    <a href="{{ route('admin.batches.show', $b) }}" class="text-amber-700 hover:text-amber-800 font-semibold">
                                        Manage
                                    </a>
                                    <a href="{{ route('admin.batches.edit', $b) }}" class="text-slate-700 hover:text-slate-900 font-medium">
                                        Edit
                                    </a>
                                    <a href="{{ route('admin.batches.printQrLabel', $b) }}" target="_blank" class="text-slate-600 hover:text-slate-900 font-medium">
                                        QR Label ↗
                                    </a>
                                    <a href="{{ route('verify.batch', $b->batch_number) }}" target="_blank" class="text-sky-700 hover:text-sky-800 font-medium">
                                        Verify ↗
                                    </a>
                                    <a href="{{ route('admin.batches.create', ['clone' => $b->id]) }}" class="text-slate-500 hover:text-slate-800 font-medium">
                                        Clone
                                    </a>
                                    <form method="POST"
                                          action="{{ route('admin.batches.destroy', $b) }}"
                                          class="inline"
                                          onsubmit="return confirm('Move batch #{{ addslashes($b->batch_number) }} to Trash?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:text-rose-700 font-medium">
                                            Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 text-center text-slate-400">
                                    No batches found matching your filters. Click "Record New Batch" to create one.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($batches->hasPages())
                <div class="p-4 border-t border-slate-200 bg-white">
                    {{ $batches->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
