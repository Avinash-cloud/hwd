<x-admin-layout title="Create Batch">
    <x-slot name="header">Record Batch</x-slot>

    <div class="mb-5 flex items-center justify-between">
        <a href="{{ route('admin.batches.index') }}" class="text-xs text-slate-500 hover:text-slate-800 transition inline-flex items-center gap-1 font-medium">
            ← Back to Batches
        </a>
    </div>

    <div class="max-w-3xl bg-white border border-slate-200 rounded-xl p-6 sm:p-8 shadow-xs">
        <div class="mb-6 pb-5 border-b border-slate-100">
            <h1 class="text-lg font-semibold text-slate-900">Record New Consecrated Batch</h1>
            <p class="text-xs text-slate-500 mt-0.5">Configure holy provenance credentials, lab certificate, ghat photo, and sacred ceremony recordings.</p>
        </div>

        @if ($cloneBatch)
            <div class="mb-5 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center justify-between gap-3">
                <div>
                    <strong class="font-semibold">Cloned from Batch #{{ $cloneBatch->batch_number }}</strong>
                    <span class="block text-[11px] text-amber-800">Ghat, purity notes, ceremony description, media, and certificate details were pre-filled with a fresh batch code.</span>
                </div>
                <a href="{{ route('admin.batches.create') }}" class="text-[11px] text-amber-800 hover:underline font-medium shrink-0">
                    Reset Blank
                </a>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.batches.store') }}" enctype="multipart/form-data">
            @csrf

            @include('admin.batches._form')

            <div class="flex items-center justify-end gap-3 pt-6 mt-6 border-t border-slate-100">
                <a href="{{ route('admin.batches.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition text-xs font-medium">
                    Cancel
                </a>
                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg text-xs shadow-xs transition">
                    Save Sacred Batch
                </button>
            </div>
        </form>
    </div>
</x-admin-layout>
