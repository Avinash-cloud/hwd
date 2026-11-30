<?php

namespace App\Http\Controllers;

use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MetaTrackingController extends Controller
{
    /**
     * Strict allowlist of client-beacon micro-events.
     * High-value conversion events (Purchase, Subscribe, Lead, CompleteRegistration, Schedule)
     * MUST only be triggered by verified server actions, never via this public beacon.
     *
     * @var array<int, string>
     */
    public const ALLOWED_BEACON_EVENTS = [
        'Search',
        'ViewContent',
        'Contact',
        'CustomizeProduct',
        'ViewCart',
    ];

    public function __construct(
        protected MetaConfigService $config,
        protected MetaEventDispatcher $dispatcher
    ) {}

    /**
     * Receive a client-side micro-conversion beacon and forward it server-to-server via Meta CAPI.
     */
    public function track(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_name' => ['required', 'string', Rule::in(self::ALLOWED_BEACON_EVENTS)],
            'event_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
            'event_source_url' => ['nullable', 'url', 'max:1000'],
            'custom_data' => ['nullable', 'array', 'max:20'],
            'custom_data.search_string' => ['nullable', 'string', 'max:255'],
            'custom_data.content_type' => ['nullable', 'string', 'max:50'],
            'custom_data.content_name' => ['nullable', 'string', 'max:255'],
            'custom_data.content_category' => ['nullable', 'string', 'max:150'],
            'custom_data.content_ids' => ['nullable', 'array', 'max:25'],
            'custom_data.content_ids.*' => ['string', 'max:100'],
            'custom_data.value' => ['nullable', 'numeric', 'min:0'],
            'custom_data.currency' => ['nullable', 'string', 'size:3'],
            'custom_data.method' => ['nullable', 'string', 'max:50'],
            'custom_data.target' => ['nullable', 'string', 'max:150'],
        ]);

        $user = $request->user();
        if (! $this->config->shouldTrackStorefrontUser($user, $request)) {
            return response()->json(['tracked' => false, 'reason' => 'excluded'], 200);
        }

        $customData = $validated['custom_data'] ?? [];
        if (isset($customData['value'])) {
            $customData['value'] = round((float) $customData['value'], 2);
            $customData['currency'] = $customData['currency'] ?? 'INR';
        }

        $this->dispatcher->queueServerEvent(
            eventName: $validated['event_name'],
            customData: $customData,
            rawUserData: [],
            eventId: $validated['event_id'],
            request: $request,
            user: $user,
            actionSource: 'website',
            eventSourceUrl: $validated['event_source_url'] ?? $request->headers->get('referer') ?? url('/')
        );

        return response()->json([
            'tracked' => true,
            'event_id' => $validated['event_id'],
        ], 202);
    }
}
