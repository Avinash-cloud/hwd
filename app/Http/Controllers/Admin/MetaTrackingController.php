<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetaTrackingEvent;
use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class MetaTrackingController extends Controller
{
    public function __construct(
        protected MetaConfigService $metaConfig,
        protected MetaEventDispatcher $metaDispatcher
    ) {}

    /**
     * Display Meta CAPI delivery logs, status breakdown, and diagnostic controls.
     */
    public function index(Request $request): View
    {
        $settings = $this->metaConfig->getSettings();
        $isCapiConfigured = $this->metaConfig->isCapiEnabled();
        $catalogFeedUrl = route('feeds.meta-catalog');

        if (! MetaTrackingEvent::hasTable()) {
            $events = new LengthAwarePaginator([], 0, 20);
            $counts = ['total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'last_24h' => 0];
            $eventNames = collect();

            return view('admin.meta-tracking.index', compact('events', 'counts', 'eventNames', 'settings', 'isCapiConfigured', 'catalogFeedUrl'));
        }

        $query = MetaTrackingEvent::latest('id');

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        if ($eventName = $request->get('event_name')) {
            $query->where('event_name', $eventName);
        }

        if ($search = trim((string) $request->get('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('event_id', 'like', "%{$search}%")
                    ->orWhere('fbtrace_id', 'like', "%{$search}%")
                    ->orWhere('event_name', 'like', "%{$search}%")
                    ->orWhere('error_message', 'like', "%{$search}%");
            });
        }

        $events = $query->paginate(20)->withQueryString();

        $counts = [
            'total' => MetaTrackingEvent::count(),
            'sent' => MetaTrackingEvent::where('status', 'sent')->count(),
            'failed' => MetaTrackingEvent::where('status', 'failed')->count(),
            'pending' => MetaTrackingEvent::where('status', 'pending')->count(),
            'last_24h' => MetaTrackingEvent::where('created_at', '>=', now()->subDay())->count(),
        ];

        $eventNames = MetaTrackingEvent::select('event_name')
            ->distinct()
            ->orderBy('event_name')
            ->pluck('event_name');

        return view('admin.meta-tracking.index', compact(
            'events',
            'counts',
            'eventNames',
            'settings',
            'isCapiConfigured',
            'catalogFeedUrl'
        ));
    }

    /**
     * Retry a failed or pending Meta CAPI event synchronously.
     */
    public function retry(MetaTrackingEvent $event): RedirectResponse
    {
        if (! $this->metaConfig->isCapiEnabled()) {
            return back()->with('error', 'Meta Conversions API is disabled or missing credentials.');
        }

        $updated = $this->metaDispatcher->retryTrackingEvent($event);

        if ($updated->status === 'sent') {
            return back()->with('success', "Event #{$updated->event_id} ({$updated->event_name}) sent successfully! FB Trace: {$updated->fbtrace_id}");
        }

        return back()->with('error', "Retry failed for #{$updated->event_id}: ".($updated->error_message ?: 'Unknown CAPI error.'));
    }

    /**
     * Send a live diagnostic CAPI test event from admin console.
     */
    public function sendTestPing(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'test_event_code' => ['nullable', 'string', 'max:50'],
        ]);

        $overrideCode = ! empty($validated['test_event_code']) ? trim($validated['test_event_code']) : null;
        $result = $this->metaDispatcher->sendDiagnosticTestEvent($overrideCode, $request);

        if ($result['success']) {
            return back()->with(
                'success',
                "Meta CAPI diagnostic test sent! Event ID: {$result['event_id']} · HTTP {$result['http_status']} · Trace: ".($result['fbtrace_id'] ?? 'N/A')
            );
        }

        return back()->with('error', $result['message']);
    }

    /**
     * Soft-delete a Meta tracking event log so it can be restored from Trash.
     */
    public function destroy(MetaTrackingEvent $event): RedirectResponse
    {
        $eventId = $event->event_id;
        $event->delete();

        return redirect()->route('admin.meta-tracking.index')->with(
            'success',
            "Meta event #{$eventId} moved to Trash and can be restored anytime."
        );
    }
}
