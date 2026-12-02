<?php

namespace App\Services\Meta;

use App\Jobs\SendMetaConversionEventJob;
use App\Models\BulkOrderInquiry;
use App\Models\ContactInquiry;
use App\Models\Membership;
use App\Models\MetaTrackingEvent;
use App\Models\Order;
use App\Models\User;
use App\Models\WaterCollectionLead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MetaEventDispatcher
{
    public function __construct(
        protected MetaConfigService $config,
        protected MetaAttributionService $attribution,
        protected MetaUserDataHasher $hasher,
        protected MetaBrowserEventBag $browserBag,
        protected MetaProductCatalogHelper $catalogHelper
    ) {}

    /**
     * Dispatch a dual browser + server-to-server Meta event with shared event_id deduplication.
     *
     * @param  array<string, mixed>  $customData
     * @param  array<string, mixed>  $rawUserData
     * @return array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}
     */
    public function dispatchDual(
        string $eventName,
        array $customData = [],
        array $rawUserData = [],
        ?string $eventId = null,
        ?Request $request = null,
        ?User $user = null,
        ?Model $trackable = null,
        bool $flashToBrowser = false,
        bool $isCustom = false,
        string $actionSource = 'website',
        ?string $eventSourceUrl = null,
        bool $skipBrowser = false,
        bool $forceServerOnly = false
    ): array {
        $resolvedEventId = $eventId ?: (string) Str::uuid();
        $resolvedUser = $user ?? $request?->user();

        $shouldTrackStorefront = $forceServerOnly || $this->config->shouldTrackStorefrontUser($resolvedUser, $request);

        if (! $skipBrowser && $this->config->isBrowserEnabled($resolvedUser, $request)) {
            if ($flashToBrowser) {
                $this->browserBag->flash($eventName, $customData, $resolvedEventId, $isCustom);
            } else {
                $this->browserBag->push($eventName, $customData, $resolvedEventId, $isCustom);
            }
        }

        if ($shouldTrackStorefront && $this->config->isCapiEnabled()) {
            $this->queueServerEvent(
                eventName: $eventName,
                customData: $customData,
                rawUserData: $rawUserData,
                eventId: $resolvedEventId,
                request: $request,
                user: $resolvedUser,
                trackable: $trackable,
                actionSource: $actionSource,
                eventSourceUrl: $eventSourceUrl
            );
        }

        return [
            'event_name' => $eventName,
            'event_id' => $resolvedEventId,
            'custom_data' => $customData,
            'is_custom' => $isCustom,
        ];
    }

    /**
     * Queue a server-side CAPI event only (e.g., webhooks, scheduled renewals, admin fulfillment).
     *
     * @param  array<string, mixed>  $customData
     * @param  array<string, mixed>  $rawUserData
     */
    public function queueServerEvent(
        string $eventName,
        array $customData = [],
        array $rawUserData = [],
        ?string $eventId = null,
        ?Request $request = null,
        ?User $user = null,
        ?Model $trackable = null,
        string $actionSource = 'website',
        ?string $eventSourceUrl = null,
        bool $sync = false,
        ?string $overrideTestCode = null
    ): ?MetaTrackingEvent {
        if (! $this->config->isCapiEnabled()) {
            return null;
        }

        $resolvedEventId = $eventId ?: (string) Str::uuid();

        if (MetaTrackingEvent::hasTable() && MetaTrackingEvent::where('event_id', $resolvedEventId)->exists()) {
            return null;
        }

        $mergedRawUser = $this->hasher->extractFromUser($user, $rawUserData);
        $signals = $this->attribution->resolveTechnicalSignals($request, $user, $trackable);

        foreach (['fbp', 'fbc', 'client_ip_address', 'client_user_agent'] as $signalKey) {
            if (empty($mergedRawUser[$signalKey]) && ! empty($signals[$signalKey])) {
                $mergedRawUser[$signalKey] = $signals[$signalKey];
            }
        }

        $userDataPayload = $this->hasher->buildCapiUserData($mergedRawUser);
        $sourceUrl = $eventSourceUrl ?: ($request?->fullUrl() ?? config('app.url'));
        $eventTime = now()->timestamp;

        $eventPayload = [
            'event_name' => $eventName,
            'event_time' => $eventTime,
            'event_id' => $resolvedEventId,
            'action_source' => $actionSource,
            'event_source_url' => $sourceUrl,
            'user_data' => $userDataPayload,
        ];

        if (! empty($customData)) {
            $eventPayload['custom_data'] = $customData;
        }

        $trackingEventId = 0;
        $trackingRecord = null;

        if (MetaTrackingEvent::hasTable()) {
            $trackingRecord = MetaTrackingEvent::create([
                'event_id' => $resolvedEventId,
                'event_name' => $eventName,
                'action_source' => $actionSource,
                'event_time' => $eventTime,
                'event_source_url' => $sourceUrl,
                'user_data_keys' => array_keys($userDataPayload),
                'custom_data' => $customData,
                'trackable_type' => $trackable?->getMorphClass(),
                'trackable_id' => $trackable?->getKey(),
                'status' => 'pending',
            ]);
            $trackingEventId = $trackingRecord->id;
        }

        if ($sync) {
            SendMetaConversionEventJob::dispatchSync($trackingEventId, $eventPayload, $overrideTestCode);

            return $trackingRecord?->fresh();
        }

        SendMetaConversionEventJob::dispatch($trackingEventId, $eventPayload, $overrideTestCode)
            ->onConnection($this->config->getQueueConnection())
            ->afterCommit();

        return $trackingRecord;
    }

    /**
     * Track PageView on public storefront/guest pages (browser always; optional CAPI).
     */
    public function trackPageView(Request $request, ?User $user = null): void
    {
        if (! $this->config->isBrowserEnabled($user, $request)) {
            return;
        }

        $eventId = 'pv_'.(string) Str::uuid();
        $this->browserBag->push('PageView', [], $eventId);

        if ($this->config->isCapiPageViewEnabled() && $this->config->isCapiEnabled()) {
            $this->queueServerEvent(
                eventName: 'PageView',
                customData: [],
                rawUserData: [],
                eventId: $eventId,
                request: $request,
                user: $user,
                actionSource: 'website',
                eventSourceUrl: $request->fullUrl()
            );
        }
    }

    /**
     * Track order Purchase across browser + CAPI (or server-only for webhooks/cron/admin).
     *
     * @return array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}|null
     */
    public function trackOrderPurchase(
        Order $order,
        ?Request $request = null,
        bool $flashToBrowser = true,
        bool $forceServerOnly = false,
        string $actionSource = 'website',
        string $eventName = 'Purchase'
    ): ?array {
        $eventId = $order->meta_purchase_event_id ?: ('purchase_ord_'.$order->order_number);

        if ($order->meta_purchase_event_id !== $eventId) {
            try {
                $order->forceFill(['meta_purchase_event_id' => $eventId])->saveQuietly();
            } catch (\Throwable) {
                // Continue even if column unavailable during partial migration
            }
        }

        $customData = $this->catalogHelper->buildOrderData($order);
        if ($eventName !== 'Purchase') {
            $customData['billing_period'] = $order->billing_period;
        }

        $rawUser = $this->hasher->extractFromOrder($order);

        return $this->dispatchDual(
            eventName: $eventName,
            customData: $customData,
            rawUserData: $rawUser,
            eventId: $eventId,
            request: $request,
            user: $order->user,
            trackable: $order,
            flashToBrowser: $flashToBrowser,
            isCustom: $eventName !== 'Purchase',
            actionSource: $actionSource,
            eventSourceUrl: $order->landing_page ?: route('orders.show', $order->order_number),
            skipBrowser: $forceServerOnly,
            forceServerOnly: $forceServerOnly
        );
    }

    /**
     * Track automated recurring subscription billing order server-to-server.
     */
    public function trackRecurringSubscriptionOrder(Order $order): ?array
    {
        $mode = $this->config->getRecurringEventMode();
        if ($mode === 'disabled') {
            return null;
        }

        $eventName = $mode === 'custom' ? 'SubscriptionRenewal' : 'Purchase';

        return $this->trackOrderPurchase(
            order: $order,
            request: null,
            flashToBrowser: false,
            forceServerOnly: true,
            actionSource: 'system_generated',
            eventName: $eventName
        );
    }

    /**
     * Track 5-Year Membership activation (`Subscribe` + optional `Purchase`).
     */
    public function trackMembershipActivation(
        Membership $membership,
        User $user,
        float $monthlyDebit,
        ?Request $request = null,
        bool $includePurchase = true,
        bool $flashToBrowser = true
    ): void {
        $fee = round((float) $membership->fee_paid, 2);
        $predictedLtv = round($fee + ($monthlyDebit * max(1, (int) $membership->validity_years) * 12), 2);
        $address = $user->defaultAddress()->first();

        $rawUser = $this->hasher->extractFromUser($user, [
            'phone' => $address?->phone ?? $user->phone,
            'city' => $address?->city,
            'state' => $address?->state,
            'postal_code' => $address?->postal_code,
        ]);

        $subEventId = $membership->meta_event_id ?: ('sub_mem_'.$membership->id);
        if ($membership->meta_event_id !== $subEventId) {
            try {
                $membership->forceFill(['meta_event_id' => $subEventId])->saveQuietly();
            } catch (\Throwable) {
            }
        }

        $this->dispatchDual(
            eventName: 'Subscribe',
            customData: [
                'content_type' => 'product',
                'content_ids' => [MetaProductCatalogHelper::MEMBERSHIP_CONTENT_ID],
                'content_name' => 'Blu Bliss 5-Year Sacred Membership',
                'value' => $fee,
                'currency' => MetaProductCatalogHelper::CURRENCY,
                'predicted_ltv' => $predictedLtv,
            ],
            rawUserData: $rawUser,
            eventId: $subEventId,
            request: $request,
            user: $user,
            trackable: $membership,
            flashToBrowser: $flashToBrowser
        );

        if ($includePurchase && $fee > 0) {
            $this->dispatchDual(
                eventName: 'Purchase',
                customData: [
                    'content_type' => 'product',
                    'content_ids' => [MetaProductCatalogHelper::MEMBERSHIP_CONTENT_ID],
                    'content_name' => 'Blu Bliss 5-Year Sacred Membership',
                    'contents' => [
                        [
                            'id' => MetaProductCatalogHelper::MEMBERSHIP_CONTENT_ID,
                            'quantity' => 1,
                            'item_price' => $fee,
                        ],
                    ],
                    'num_items' => 1,
                    'value' => $fee,
                    'currency' => MetaProductCatalogHelper::CURRENCY,
                    'order_id' => $membership->resolved_invoice_number,
                ],
                rawUserData: $rawUser,
                eventId: 'purchase_mem_'.$membership->id,
                request: $request,
                user: $user,
                trackable: $membership,
                flashToBrowser: $flashToBrowser
            );
        }
    }

    /**
     * Track Kumbh Water Collection Lead and optional Purchase.
     */
    public function trackWaterCollection(
        WaterCollectionLead $lead,
        bool $trackPurchase,
        ?Request $request = null,
        bool $flashToBrowser = true,
        bool $serverOnly = false
    ): void {
        $contentId = $this->catalogHelper->waterPackageContentId((int) ($lead->package_id ?? 0));
        $totalPrice = round((float) $lead->total_price, 2);
        $rawUser = [
            'email' => $lead->email,
            'phone' => $lead->mobile,
            'full_name' => $lead->name,
            'city' => $lead->delivery_city,
            'state' => $lead->delivery_state,
            'postal_code' => $lead->delivery_pincode,
            'country' => 'in',
            'external_id' => 'hb_water_'.$lead->lead_number,
        ];

        $leadEventId = $lead->meta_event_id ?: ('lead_water_'.$lead->lead_number);
        if ($lead->meta_event_id !== $leadEventId) {
            try {
                $lead->forceFill(['meta_event_id' => $leadEventId])->saveQuietly();
            } catch (\Throwable) {
            }
        }

        if (! $serverOnly) {
            $this->dispatchDual(
                eventName: 'Lead',
                customData: [
                    'content_type' => 'product',
                    'content_ids' => [$contentId],
                    'content_name' => $lead->package_name ?? 'Haridwar Kumbh 2027 Ganga Jal Collection',
                    'content_category' => 'Ganga Jal Collection',
                    'value' => $totalPrice,
                    'currency' => MetaProductCatalogHelper::CURRENCY,
                ],
                rawUserData: $rawUser,
                eventId: $leadEventId,
                request: $request,
                trackable: $lead,
                flashToBrowser: $flashToBrowser
            );
        }

        if ($trackPurchase && $totalPrice > 0) {
            $this->dispatchDual(
                eventName: 'Purchase',
                customData: [
                    'content_type' => 'product',
                    'content_ids' => [$contentId],
                    'content_name' => $lead->package_name ?? 'Haridwar Kumbh 2027 Ganga Jal Collection',
                    'contents' => [
                        [
                            'id' => $contentId,
                            'quantity' => (int) ($lead->quantity_count ?: 1),
                            'item_price' => round((float) ($lead->unit_price ?: $totalPrice), 2),
                        ],
                    ],
                    'num_items' => (int) ($lead->quantity_count ?: 1),
                    'value' => $totalPrice,
                    'currency' => MetaProductCatalogHelper::CURRENCY,
                    'order_id' => $lead->lead_number,
                    'payment_method' => $lead->payment_method,
                ],
                rawUserData: $rawUser,
                eventId: 'purchase_water_'.$lead->lead_number,
                request: $request,
                trackable: $lead,
                flashToBrowser: $flashToBrowser,
                actionSource: $serverOnly ? 'other' : 'website',
                eventSourceUrl: route('water-collection.confirmed', ['lead_number' => $lead->lead_number]),
                skipBrowser: $serverOnly,
                forceServerOnly: $serverOnly
            );
        }
    }

    /**
     * Track Online Puja booking (`Schedule` + `Purchase` when paid).
     *
     * @param  array<string, mixed>  $rawUserData
     */
    public function trackOnlinePujaBooking(
        ContactInquiry $inquiry,
        string $packageName,
        float $amount,
        array $rawUserData,
        bool $trackPurchase,
        ?Request $request = null,
        bool $flashToBrowser = true
    ): void {
        $contentId = $this->catalogHelper->pujaPackageContentId($amount);
        $roundedAmount = round($amount, 2);

        $this->dispatchDual(
            eventName: 'Schedule',
            customData: [
                'content_type' => 'product',
                'content_ids' => [$contentId],
                'content_name' => $packageName,
                'content_category' => 'Online Puja',
                'value' => $roundedAmount,
                'currency' => MetaProductCatalogHelper::CURRENCY,
            ],
            rawUserData: $rawUserData,
            eventId: 'schedule_puja_'.$inquiry->id,
            request: $request,
            trackable: $inquiry,
            flashToBrowser: $flashToBrowser
        );

        if ($trackPurchase && $roundedAmount > 0) {
            $this->dispatchDual(
                eventName: 'Purchase',
                customData: [
                    'content_type' => 'product',
                    'content_ids' => [$contentId],
                    'content_name' => $packageName,
                    'contents' => [
                        [
                            'id' => $contentId,
                            'quantity' => 1,
                            'item_price' => $roundedAmount,
                        ],
                    ],
                    'num_items' => 1,
                    'value' => $roundedAmount,
                    'currency' => MetaProductCatalogHelper::CURRENCY,
                    'order_id' => 'PUJA-'.$inquiry->id,
                    'payment_method' => $inquiry->payment_method,
                ],
                rawUserData: $rawUserData,
                eventId: 'purchase_puja_'.$inquiry->id,
                request: $request,
                trackable: $inquiry,
                flashToBrowser: $flashToBrowser
            );
        }
    }

    /**
     * Track Bulk Order Inquiry (`Lead`).
     *
     * @return array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}
     */
    public function trackBulkInquiry(BulkOrderInquiry $inquiry, ?Request $request = null): array
    {
        $contentId = $inquiry->product_id
            ? $this->catalogHelper->productContentId((int) $inquiry->product_id)
            : 'HB-BULK-INQUIRY';

        return $this->dispatchDual(
            eventName: 'Lead',
            customData: [
                'content_type' => 'product',
                'content_ids' => [$contentId],
                'content_name' => $inquiry->product_name,
                'content_category' => 'Bulk Inquiry',
                'num_items' => (int) $inquiry->quantity,
            ],
            rawUserData: [
                'email' => $inquiry->email,
                'phone' => $inquiry->phone,
                'full_name' => $inquiry->name,
                'city' => $inquiry->city,
                'state' => $inquiry->state,
                'postal_code' => $inquiry->pincode,
                'country' => 'in',
                'external_id' => 'hb_bulk_'.$inquiry->id,
            ],
            eventId: 'lead_bulk_'.$inquiry->id,
            request: $request,
            trackable: $inquiry,
            skipBrowser: ($request && ($request->expectsJson() || $request->ajax() || $request->is('api/*'))),
            flashToBrowser: ! ($request && ($request->expectsJson() || $request->ajax() || $request->is('api/*')))
        );
    }

    /**
     * Track Contact / Astrology inquiry (`Contact`).
     *
     * @return array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}
     */
    public function trackContactInquiry(ContactInquiry $inquiry, ?Request $request = null, bool $flashToBrowser = true): array
    {
        return $this->dispatchDual(
            eventName: 'Contact',
            customData: [
                'content_name' => $inquiry->subject,
                'content_category' => 'Contact Inquiry',
            ],
            rawUserData: [
                'email' => $inquiry->email,
                'phone' => $inquiry->phone,
                'full_name' => $inquiry->name,
                'country' => 'in',
                'external_id' => 'hb_contact_'.$inquiry->id,
            ],
            eventId: 'contact_inq_'.$inquiry->id,
            request: $request,
            trackable: $inquiry,
            flashToBrowser: $flashToBrowser
        );
    }

    /**
     * Track new user registration (`CompleteRegistration`).
     */
    public function trackRegistration(User $user, string $method, ?Request $request = null, bool $flashToBrowser = true): void
    {
        $this->dispatchDual(
            eventName: 'CompleteRegistration',
            customData: [
                'registration_method' => $method,
                'status' => true,
            ],
            rawUserData: $this->hasher->extractFromUser($user),
            eventId: 'reg_user_'.$user->id,
            request: $request,
            user: $user,
            trackable: $user,
            flashToBrowser: $flashToBrowser
        );
    }

    /**
     * Send a synchronous diagnostic test event to Meta CAPI and return full status details.
     *
     * @return array{success: bool, message: string, event_id: ?string, fbtrace_id: ?string, http_status: ?int}
     */
    public function sendDiagnosticTestEvent(?string $overrideTestCode = null, ?Request $request = null): array
    {
        if (! $this->config->getPixelId() || ! $this->config->hasAccessToken()) {
            return [
                'success' => false,
                'message' => 'Please configure both Meta Pixel ID and CAPI Access Token before sending a test event.',
                'event_id' => null,
                'fbtrace_id' => null,
                'http_status' => null,
            ];
        }

        if (! $this->config->isCapiEnabled()) {
            return [
                'success' => false,
                'message' => 'Enable both Meta Pixel Tracking and Server-Side CAPI before sending a diagnostic ping.',
                'event_id' => null,
                'fbtrace_id' => null,
                'http_status' => null,
            ];
        }

        $eventId = 'diag_test_'.(string) Str::uuid();

        try {
            $record = $this->queueServerEvent(
                eventName: 'PageView',
                customData: ['diagnostic_ping' => true],
                rawUserData: [
                    'email' => $request?->user()?->email ?? 'diagnostic@haridwarbliss.com',
                    'country' => 'in',
                ],
                eventId: $eventId,
                request: $request,
                user: $request?->user(),
                actionSource: 'website',
                eventSourceUrl: url('/'),
                sync: true,
                overrideTestCode: $overrideTestCode
            );

            if (! $record) {
                return [
                    'success' => false,
                    'message' => 'Could not create diagnostic CAPI event record.',
                    'event_id' => $eventId,
                    'fbtrace_id' => null,
                    'http_status' => null,
                ];
            }

            if ($record->status === 'sent') {
                return [
                    'success' => true,
                    'message' => 'Diagnostic CAPI event accepted by Meta Graph API.',
                    'event_id' => $eventId,
                    'fbtrace_id' => $record->fbtrace_id,
                    'http_status' => $record->http_status,
                ];
            }

            return [
                'success' => false,
                'message' => $record->error_message ?: 'Meta Graph API rejected the test event.',
                'event_id' => $eventId,
                'fbtrace_id' => $record->fbtrace_id,
                'http_status' => $record->http_status,
            ];
        } catch (\Throwable $e) {
            Log::channel('meta')->error('Diagnostic CAPI test failed: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Network error communicating with Meta Graph API: '.$e->getMessage(),
                'event_id' => $eventId,
                'fbtrace_id' => null,
                'http_status' => null,
            ];
        }
    }

    /**
     * Retry a failed or pending MetaTrackingEvent synchronously by rebuilding user_data from its trackable model.
     */
    public function retryTrackingEvent(MetaTrackingEvent $event): MetaTrackingEvent
    {
        if (! $this->config->isCapiEnabled()) {
            return $event;
        }

        $trackable = $event->trackable;
        $rawUser = [];
        $user = null;

        if ($trackable instanceof Order) {
            $rawUser = $this->hasher->extractFromOrder($trackable);
            $user = $trackable->user;
        } elseif ($trackable instanceof Membership) {
            $user = $trackable->user;
            $rawUser = $this->hasher->extractFromUser($user);
        } elseif ($trackable instanceof WaterCollectionLead) {
            $rawUser = [
                'email' => $trackable->email,
                'phone' => $trackable->mobile,
                'full_name' => $trackable->name,
                'city' => $trackable->delivery_city,
                'state' => $trackable->delivery_state,
                'postal_code' => $trackable->delivery_pincode,
                'country' => 'in',
                'external_id' => 'hb_water_'.$trackable->lead_number,
            ];
        } elseif ($trackable instanceof BulkOrderInquiry) {
            $rawUser = [
                'email' => $trackable->email,
                'phone' => $trackable->phone,
                'full_name' => $trackable->name,
                'city' => $trackable->city,
                'state' => $trackable->state,
                'postal_code' => $trackable->pincode,
                'country' => 'in',
                'external_id' => 'hb_bulk_'.$trackable->id,
            ];
        } elseif ($trackable instanceof ContactInquiry) {
            $rawUser = [
                'email' => $trackable->email,
                'phone' => $trackable->phone,
                'full_name' => $trackable->name,
                'country' => 'in',
                'external_id' => 'hb_contact_'.$trackable->id,
            ];
        } elseif ($trackable instanceof User) {
            $user = $trackable;
            $rawUser = $this->hasher->extractFromUser($user);
        } else {
            $rawUser = ['country' => 'in'];
        }

        $signals = $this->attribution->resolveTechnicalSignals(null, $user, $trackable);
        foreach (['fbp', 'fbc', 'client_ip_address', 'client_user_agent'] as $signalKey) {
            if (empty($rawUser[$signalKey]) && ! empty($signals[$signalKey])) {
                $rawUser[$signalKey] = $signals[$signalKey];
            }
        }

        $payload = [
            'event_name' => $event->event_name,
            'event_time' => $event->event_time,
            'event_id' => $event->event_id,
            'action_source' => $event->action_source ?: 'website',
            'event_source_url' => $event->event_source_url ?: url('/'),
            'user_data' => $this->hasher->buildCapiUserData($rawUser),
        ];

        if (! empty($event->custom_data)) {
            $payload['custom_data'] = $event->custom_data;
        }

        $event->update(['status' => 'pending', 'error_message' => null]);

        SendMetaConversionEventJob::dispatchSync($event->id, $payload);

        return $event->fresh();
    }
}
