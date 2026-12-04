<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <title>Batch QR Label - {{ $batch->batch_number }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            @media print {
                .no-print { display: none !important; }
                body { background: white !important; padding: 0 !important; }
                .print-sheet { box-shadow: none !important; border-color: #cbd5e1 !important; }
            }
        </style>
    </head>
    <body class="bg-slate-100 p-4 sm:p-8 text-slate-900 font-sans" x-data="{ layout: 'single' }">
        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Print Controls -->
            <div class="no-print bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                <div class="flex items-center gap-3">
                    <a href="{{ route('admin.batches.show', $batch) }}" class="text-xs text-slate-500 hover:text-slate-900 font-medium">
                        ← Back to Batch
                    </a>
                    <span class="text-slate-300">|</span>
                    <span class="text-xs font-semibold text-slate-700">Batch #{{ $batch->batch_number }} QR Labels</span>
                </div>

                <div class="flex items-center gap-2">
                    <div class="flex rounded-lg bg-slate-100 p-0.5 text-xs">
                        <button type="button"
                                @click="layout = 'single'"
                                :class="layout === 'single' ? 'bg-white text-slate-900 shadow-xs font-semibold' : 'text-slate-600'"
                                class="px-3 py-1.5 rounded-md transition">
                            Single Certificate Card
                        </button>
                        <button type="button"
                                @click="layout = 'sheet'"
                                :class="layout === 'sheet' ? 'bg-white text-slate-900 shadow-xs font-semibold' : 'text-slate-600'"
                                class="px-3 py-1.5 rounded-md transition">
                            6-Up Bottle Stickers
                        </button>
                    </div>

                    <a href="{{ route('admin.batches.downloadQr', $batch) }}"
                       class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-medium rounded-lg transition">
                        Download SVG
                    </a>
                    <button type="button"
                            onclick="window.print()"
                            class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium rounded-lg transition">
                        Print Label
                    </button>
                </div>
            </div>

            <!-- Single Certificate Label -->
            <div x-show="layout === 'single'" class="print-sheet max-w-xl mx-auto bg-white border-2 border-amber-400 rounded-2xl p-8 shadow-sm space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-amber-200">
                    <div class="flex items-center gap-3">
                        <img src="{{ asset('images/logo.png') }}" alt="Haridwar Bliss" class="w-11 h-11 rounded-lg object-cover ring-1 ring-slate-200 shrink-0">
                        <div>
                            <h1 class="text-base font-bold text-slate-900 text-left">Haridwar Bliss — Sacred Provenance</h1>
                            <p class="text-[11px] text-slate-500">100% Untouched Pure Haridwar Gangajal</p>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-amber-100 text-amber-900 border border-amber-300">
                        QR Verified
                    </span>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-6">
                    <div class="w-40 h-40 p-2 bg-white border-2 border-slate-300 rounded-xl shrink-0 flex items-center justify-center">
                        <img src="{!! $qrSvg !!}" alt="QR Code for {{ $batch->batch_number }}" class="w-full h-full object-contain">
                    </div>

                    <div class="space-y-2.5 text-xs flex-1">
                        <div>
                            <span class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold block">Batch Code</span>
                            <span class="font-mono font-bold text-lg text-slate-900">{{ $batch->batch_number }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold block">Sourcing Ghat</span>
                            <span class="font-semibold text-slate-800">{{ $batch->sourcing_ghat }}</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3 pt-1">
                            <div>
                                <span class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold block">Collected</span>
                                <span class="font-medium text-slate-800">{{ $batch->collection_date?->format('d M Y') }}</span>
                            </div>
                            <div>
                                <span class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold block">Sealed</span>
                                <span class="font-medium text-slate-800">{{ $batch->packaging_date?->format('d M Y') }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-200 text-center space-y-1">
                    <p class="text-[11px] font-medium text-slate-700">Scan QR code to verify lab purity assay & Haridwar collection record</p>
                    <p class="text-[10px] font-mono text-slate-500 break-all">{{ $verificationUrl }}</p>
                </div>
            </div>

            <!-- 6-Up Bottle Sticker Sheet -->
            <div x-show="layout === 'sheet'" x-cloak class="grid grid-cols-2 gap-4">
                @for ($i = 0; $i < 6; $i++)
                    <div class="print-sheet bg-white border border-slate-300 rounded-xl p-4 flex items-center gap-4">
                        <div class="w-24 h-24 p-1 border border-slate-300 rounded-lg shrink-0 flex items-center justify-center bg-white">
                            <img src="{!! $qrSvg !!}" alt="QR Code for {{ $batch->batch_number }}" class="w-full h-full object-contain">
                        </div>
                        <div class="min-w-0 space-y-1 text-xs">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-amber-800 block">Haridwar Bliss · Pure Gangajal</span>
                            <div class="font-mono font-bold text-sm text-slate-900">{{ $batch->batch_number }}</div>
                            <div class="text-[11px] text-slate-600 truncate">{{ $batch->sourcing_ghat }}</div>
                            <div class="text-[10px] text-slate-500">
                                Collected: {{ $batch->collection_date?->format('d M Y') }} · Sealed: {{ $batch->packaging_date?->format('d M Y') }}
                            </div>
                            <div class="text-[10px] font-semibold text-sky-700">Scan to verify lab purity report</div>
                        </div>
                    </div>
                @endfor
            </div>
        </div>
    </body>
</html>
