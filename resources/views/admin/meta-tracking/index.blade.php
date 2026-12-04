<x-admin-layout title="Meta Pixel & CAPI Monitor">
    <x-slot name="header">Meta Pixel &amp; Conversions API</x-slot>

    <div class="space-y-6 text-xs text-slate-700">
        <!-- Top Header & Actions -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold text-slate-900">Meta Conversions API Delivery Monitor</h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Inspect server-to-server Graph API deliveries, deduplication event IDs, trace IDs, and test event connectivity.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.settings.index') }}#meta-pixel-settings"
                   class="px-3.5 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 rounded-lg font-medium transition">
                    Configure Pixel Settings
                </a>
                <a href="{{ $catalogFeedUrl }}" target="_blank"
                   class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-lg font-medium transition">
                    Catalog XML Feed ↗
                </a>
            </div>
        </div>

        <!-- Status Summary Banner -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 flex-1">
                <div>
                    <span class="text-[11px] text-slate-400 uppercase font-semibold block">Browser Pixel</span>
                    <span class="inline-flex items-center gap-1.5 mt-1 font-bold {{ ($settings['pixel_enabled'] && $settings['pixel_id']) ? 'text-emerald-700' : 'text-slate-500' }}">
                        <span class="w-2 h-2 rounded-full {{ ($settings['pixel_enabled'] && $settings['pixel_id']) ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                        {{ ($settings['pixel_enabled'] && $settings['pixel_id']) ? 'Active ('.$settings['pixel_id'].')' : 'Disabled' }}
                    </span>
                </div>
                <div>
                    <span class="text-[11px] text-slate-400 uppercase font-semibold block">Server-to-Server CAPI</span>
                    <span class="inline-flex items-center gap-1.5 mt-1 font-bold {{ $isCapiConfigured ? 'text-emerald-700' : 'text-amber-700' }}">
                        <span class="w-2 h-2 rounded-full {{ $isCapiConfigured ? 'bg-emerald-500' : 'bg-amber-400' }}"></span>
                        {{ $isCapiConfigured ? 'Ready ('.$settings['graph_api_version'].')' : 'Missing Token / Disabled' }}
                    </span>
                </div>
                <div>
                    <span class="text-[11px] text-slate-400 uppercase font-semibold block">Test Event Mode</span>
                    <span class="mt-1 inline-block font-mono font-bold {{ $settings['test_event_code'] ? 'text-amber-700' : 'text-slate-600' }}">
                        {{ $settings['test_event_code'] ?: 'Production (None)' }}
                    </span>
                </div>
                <div>
                    <span class="text-[11px] text-slate-400 uppercase font-semibold block">Recurring / COD Policy</span>
                    <span class="mt-1 inline-block text-slate-800 font-medium">
                        COD: {{ $settings['cod_purchase_trigger'] === 'on_delivered' ? 'On Delivery' : 'On Order' }}
                        · Sub: {{ ucfirst($settings['recurring_event_mode']) }}
                    </span>
                </div>
            </div>

            <!-- Diagnostic Ping Form -->
            <form method="POST" action="{{ route('admin.meta-tracking.test-ping') }}" class="flex items-center gap-2 shrink-0 pt-3 lg:pt-0 border-t lg:border-t-0 lg:border-l border-slate-100 lg:pl-4">
                @csrf
                <input type="text"
                       name="test_event_code"
                       value="{{ $settings['test_event_code'] }}"
                       placeholder="Optional TEST12345"
                       class="w-36 px-2.5 py-2 border border-slate-300 rounded-lg text-xs font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                <button type="submit"
                        class="px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-semibold rounded-lg text-xs shadow-xs transition cursor-pointer">
                    Send CAPI Test Ping
                </button>
            </form>
        </div>

        <!-- Metric Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <span class="text-[11px] text-slate-400 uppercase font-semibold">Total Logged</span>
                <div class="text-xl font-bold text-slate-900 mt-1 font-mono">{{ number_format($counts['total']) }}</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <span class="text-[11px] text-slate-400 uppercase font-semibold">Last 24 Hours</span>
                <div class="text-xl font-bold text-slate-900 mt-1 font-mono">{{ number_format($counts['last_24h']) }}</div>
            </div>
            <div class="bg-white border border-emerald-200 rounded-xl p-4">
                <span class="text-[11px] text-emerald-700 uppercase font-semibold">Delivered (Sent)</span>
                <div class="text-xl font-bold text-emerald-700 mt-1 font-mono">{{ number_format($counts['sent']) }}</div>
            </div>
            <div class="bg-white border border-amber-200 rounded-xl p-4">
                <span class="text-[11px] text-amber-700 uppercase font-semibold">Pending Queue</span>
                <div class="text-xl font-bold text-amber-700 mt-1 font-mono">{{ number_format($counts['pending']) }}</div>
            </div>
            <div class="bg-white border border-rose-200 rounded-xl p-4">
                <span class="text-[11px] text-rose-700 uppercase font-semibold">Failed</span>
                <div class="text-xl font-bold text-rose-700 mt-1 font-mono">{{ number_format($counts['failed']) }}</div>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" action="{{ route('admin.meta-tracking.index') }}"
              class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center gap-3">
            <input type="text"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Search event_id, fbtrace_id, error..."
                   class="w-64 px-3 py-1.5 border border-slate-300 rounded-lg text-xs focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />

            <select name="status" class="px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                <option value="">All Statuses</option>
                @foreach (['sent', 'pending', 'failed', 'skipped'] as $st)
                    <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
                @endforeach
            </select>

            <select name="event_name" class="px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                <option value="">All Events</option>
                @foreach ($eventNames as $evName)
                    <option value="{{ $evName }}" {{ request('event_name') === $evName ? 'selected' : '' }}>{{ $evName }}</option>
                @endforeach
            </select>

            <button type="submit" class="px-4 py-1.5 bg-slate-900 hover:bg-slate-800 text-white rounded-lg font-medium">
                Filter
            </button>
            @if (request()->hasAny(['search', 'status', 'event_name']))
                <a href="{{ route('admin.meta-tracking.index') }}" class="text-amber-700 hover:underline font-medium">Reset</a>
            @endif
        </form>

        <!-- Events Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3 font-semibold">Event &amp; ID</th>
                            <th class="px-4 py-3 font-semibold">Source &amp; Value</th>
                            <th class="px-4 py-3 font-semibold">Matched Signals</th>
                            <th class="px-4 py-3 font-semibold">Status &amp; Trace</th>
                            <th class="px-4 py-3 font-semibold">Time</th>
                            <th class="px-4 py-3 font-semibold text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($events as $evt)
                            <tr class="hover:bg-slate-50/60 align-top">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">{{ $evt->event_name }}</div>
                                    <div class="font-mono text-[10px] text-slate-500 mt-0.5 select-all">{{ $evt->event_id }}</div>
                                    @if ($evt->trackable_type)
                                        <span class="inline-block mt-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-mono">
                                            {{ class_basename($evt->trackable_type) }} #{{ $evt->trackable_id }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold uppercase">
                                        {{ $evt->action_source }}
                                    </span>
                                    @if (isset($evt->custom_data['value']))
                                        <div class="font-mono font-bold text-slate-900 mt-1">
                                            {{ $evt->custom_data['currency'] ?? 'INR' }} {{ number_format((float) $evt->custom_data['value'], 2) }}
                                        </div>
                                    @endif
                                    @if (! empty($evt->custom_data['order_id']))
                                        <div class="text-[10px] text-slate-500 font-mono">Order: {{ $evt->custom_data['order_id'] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1 max-w-xs">
                                        @foreach (($evt->user_data_keys ?? []) as $key)
                                            <span class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 font-mono text-[10px]">
                                                {{ $key }}
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    @php
                                        $badgeClass = match ($evt->status) {
                                            'sent' => 'bg-emerald-100 text-emerald-800',
                                            'failed' => 'bg-rose-100 text-rose-800',
                                            'pending' => 'bg-amber-100 text-amber-800',
                                            default => 'bg-slate-100 text-slate-700',
                                        };
                                    @endphp
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $badgeClass }}">
                                        {{ $evt->status }}
                                    </span>
                                    @if ($evt->http_status)
                                        <span class="text-[10px] font-mono text-slate-500 ml-1">HTTP {{ $evt->http_status }}</span>
                                    @endif
                                    @if ($evt->fbtrace_id)
                                        <div class="text-[10px] font-mono text-slate-500 mt-1">Trace: {{ $evt->fbtrace_id }}</div>
                                    @endif
                                    @if ($evt->error_message)
                                        <div class="text-[10px] text-rose-700 mt-1 max-w-xs break-words">{{ $evt->error_message }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-500 whitespace-nowrap">
                                    <div>{{ $evt->created_at?->format('M d, H:i:s') }}</div>
                                    @if ($evt->sent_at)
                                        <div class="text-[10px] text-emerald-700">Sent {{ $evt->sent_at->diffForHumans() }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                    @if (in_array($evt->status, ['failed', 'pending'], true))
                                        <form method="POST" action="{{ route('admin.meta-tracking.retry', $evt->id) }}" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded text-[11px] font-semibold cursor-pointer">
                                                Retry
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-[10px] text-slate-400">OK</span>
                                    @endif

                                    <form method="POST" action="{{ route('admin.meta-tracking.destroy', $evt->id) }}" class="inline" onsubmit="return confirm('Move Meta event #{{ addslashes($evt->event_id) }} to Trash?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:text-rose-700 font-medium text-[11px] cursor-pointer">
                                            Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                    No Meta Conversions API events logged yet. Enable Meta Pixel &amp; CAPI in Settings or send a test ping above.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($events->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $events->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
