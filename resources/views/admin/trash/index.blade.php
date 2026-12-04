<x-admin-layout title="Trash & Restore">
    <x-slot name="header">Trash &amp; Restore</x-slot>

    <div class="space-y-5 mb-8">
        <!-- Header & Global Actions -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">Trash &amp; Deleted Records ({{ $counts['all'] }})</h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    All admin deletions are soft-deleted. Restore records to bring them back with all links and media intact, or permanently delete them.
                </p>
            </div>

            @if ($counts['all'] > 0)
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <form method="POST"
                          action="{{ route('admin.trash.restoreAll') }}"
                          onsubmit="return confirm('Restore all soft-deleted records in this view?')">
                        @csrf
                        <input type="hidden" name="type" value="{{ $currentType }}">
                        <button type="submit"
                                class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-medium rounded-lg shadow-xs transition">
                            Restore All{{ $currentType !== 'all' ? ' ('.$registry[$currentType]['label'].')' : '' }}
                        </button>
                    </form>

                    <form method="POST"
                          action="{{ route('admin.trash.empty') }}"
                          onsubmit="return confirm('PERMANENTLY delete all records in this trash view? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="type" value="{{ $currentType }}">
                        <button type="submit"
                                class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-medium rounded-lg transition">
                            Empty Trash{{ $currentType !== 'all' ? ' ('.$registry[$currentType]['label'].')' : '' }}
                        </button>
                    </form>
                </div>
            @endif
        </div>

        <!-- Resource Type Filter Tabs -->
        <div class="flex flex-wrap items-center gap-1.5 border-b border-slate-200 pb-3 text-xs">
            <a href="{{ route('admin.trash.index', array_filter(['search' => $search])) }}"
               class="px-3 py-1.5 rounded-lg font-medium transition {{ $currentType === 'all' ? 'bg-slate-900 text-white font-semibold' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 bg-white border border-slate-200' }}">
                All Deleted ({{ $counts['all'] }})
            </a>

            @foreach ($registry as $key => $config)
                @if (($counts[$key] ?? 0) > 0 || $currentType === $key)
                    <a href="{{ route('admin.trash.index', array_filter(['type' => $key, 'search' => $search])) }}"
                       class="px-3 py-1.5 rounded-lg font-medium transition {{ $currentType === $key ? 'bg-amber-600 text-white font-semibold shadow-xs' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100 bg-white border border-slate-200' }}">
                        {{ $config['label'] }} ({{ $counts[$key] ?? 0 }})
                    </a>
                @endif
            @endforeach
        </div>

        <!-- Search Bar -->
        <div class="bg-white border border-slate-200 rounded-xl p-3.5">
            <form method="GET" action="{{ route('admin.trash.index') }}" class="flex flex-wrap items-center gap-3 text-xs">
                <select name="type" class="px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 text-xs">
                    <option value="all">All Resource Types</option>
                    @foreach ($registry as $key => $config)
                        <option value="{{ $key }}" {{ $currentType === $key ? 'selected' : '' }}>
                            {{ $config['label'] }} ({{ $counts[$key] ?? 0 }})
                        </option>
                    @endforeach
                </select>

                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="Search deleted items by code, title, name, email..."
                       class="flex-1 min-w-[220px] px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600 text-xs" />

                <button type="submit" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg transition">
                    Filter
                </button>

                @if ($currentType !== 'all' || $search !== '')
                    <a href="{{ route('admin.trash.index') }}" class="px-2.5 py-2 text-slate-400 hover:text-slate-700">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <!-- Trashed Items Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold text-[11px] uppercase tracking-wider">
                            <th class="py-3 px-4">Type</th>
                            <th class="py-3 px-4">Record</th>
                            <th class="py-3 px-4">Details</th>
                            <th class="py-3 px-4">Deleted At</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($items as $item)
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $item['label'] }}
                                    </span>
                                    <span class="ml-1 font-mono text-[10px] text-slate-400">#{{ $item['id'] }}</span>
                                </td>

                                <td class="py-3 px-4 font-semibold text-slate-900">
                                    {{ $item['title'] }}
                                </td>

                                <td class="py-3 px-4 text-slate-600">
                                    {{ $item['subtitle'] }}
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap text-slate-500">
                                    @if ($item['deleted_at'])
                                        <div>{{ $item['deleted_at']->format('d M Y, h:i A') }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $item['deleted_at']->diffForHumans() }}</div>
                                    @endif
                                </td>

                                <td class="py-3 px-4 text-right whitespace-nowrap space-x-2">
                                    <form method="POST"
                                          action="{{ route('admin.trash.restore', ['type' => $item['type'], 'id' => $item['id']]) }}"
                                          class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="px-2.5 py-1 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-semibold transition">
                                            Restore
                                        </button>
                                    </form>

                                    <form method="POST"
                                          action="{{ route('admin.trash.forceDelete', ['type' => $item['type'], 'id' => $item['id']]) }}"
                                          class="inline"
                                          onsubmit="return confirm('Permanently delete {{ addslashes($item['title']) }}? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="px-2.5 py-1 rounded-md text-rose-600 hover:bg-rose-50 font-medium transition">
                                            Delete Forever
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-12 text-center text-slate-400">
                                    Trash is empty. Any records deleted in the admin console will appear here for restoration.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($items->hasPages())
                <div class="p-4 border-t border-slate-200 bg-white">
                    {{ $items->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
