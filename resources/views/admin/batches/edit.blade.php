<x-admin-layout title="Edit Batch">
    <x-slot name="header">Edit Batch</x-slot>

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.batches.index') }}" class="text-xs text-slate-500 hover:text-slate-800 transition inline-flex items-center gap-1 font-medium">
            ← Back to Batches
        </a>
        <div class="flex items-center gap-3 text-xs">
            <a href="{{ route('admin.batches.show', $batch) }}" class="text-amber-700 hover:text-amber-800 font-medium">
                View & Manage Batch
            </a>
            <span class="text-slate-300">·</span>
            <a href="{{ route('admin.batches.printQrLabel', $batch) }}" target="_blank" class="text-slate-600 hover:text-slate-900 font-medium">
                Print QR Label ↗
            </a>
            <span class="text-slate-300">·</span>
            <a href="{{ route('verify.batch', $batch->batch_number) }}" target="_blank" class="text-slate-600 hover:text-slate-900 font-medium">
                Public QR Page ↗
            </a>
        </div>
    </div>

    <div class="max-w-3xl bg-white border border-slate-200 rounded-xl p-6 sm:p-8 shadow-xs">
        <div class="mb-6 pb-5 border-b border-slate-100 flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-lg font-semibold text-slate-900">Edit Batch #{{ $batch->batch_number }}</h1>
                    @if ($isActiveCheckoutBatch)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                            ★ Active Checkout Batch
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Linked to {{ $batch->products_count }} product(s) and {{ $batch->orders_count }} order(s).
                </p>
            </div>

            <a href="{{ route('admin.batches.create', ['clone' => $batch->id]) }}"
               class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium transition">
                Clone as New Batch
            </a>
        </div>

        <form method="POST" action="{{ route('admin.batches.update', $batch) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            @include('admin.batches._form')

            <div class="flex items-center justify-end gap-3 pt-6 mt-6 border-t border-slate-100">
                <a href="{{ route('admin.batches.show', $batch) }}" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition text-xs font-medium">
                    Cancel
                </a>
                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg text-xs shadow-xs transition">
                    Update Batch
                </button>
            </div>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-100 flex items-center justify-between gap-4">
            <div class="text-xs text-slate-500">
                <strong class="text-slate-700 block">Move Batch to Trash</strong>
                <span>Linked orders ({{ $batch->orders_count }}) and products ({{ $batch->products_count }}) are preserved and this batch can be restored from Trash.</span>
            </div>
            <form method="POST" action="{{ route('admin.batches.destroy', $batch) }}" onsubmit="return confirm('Move batch #{{ addslashes($batch->batch_number) }} to Trash?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-3.5 py-2 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-medium transition">
                    Move to Trash
                </button>
            </form>
        </div>
    </div>
</x-admin-layout>
