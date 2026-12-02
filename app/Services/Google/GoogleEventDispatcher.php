<?php

namespace App\Services\Google;

use App\Jobs\SendGa4MeasurementEventJob;
use App\Models\BulkOrderInquiry;
use App\Models\ContactInquiry;
use App\Models\Membership;
use App\Models\Order;
use App\Models\User;
use App\Models\WaterCollectionLead;
use App\Services\Meta\MetaProductCatalogHelper;
use App\Services\Meta\MetaUserDataHasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleEventDispatcher
{
    public function __construct(
        protected GoogleConfigService $config,
        protected GoogleBrowserEventBag $browserBag,
        protected GoogleEcommerceHelper $ecommerceHelper,
        protected GoogleAttributionService $attribution,
        protected MetaUserDataHasher $userHasher
    ) {}

    /**
     * Queue a GA4 / Google Ads event for the browser dataLayer (or return prepared payload for AJAX).
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $rawUserData
     * @return array{
     *     event_name: string,
     *     event_id: string,
     *     params: array<string, mixed>,
     *     ads_key: ?string,
     *     user_data: array<string, mixed>
     * }
     */
    public function dispatchBrowser(
        string $eventName,
        array $params = [],
        array $rawUserData = [],
        ?string $eventId = null,
        ?Request $request = null,
        ?User $user = null,
        bool $flashToBrowser = false,
        ?string $adsKey = null,
        bool $skipBrowser = false
    ): array {
        $resolvedEventId = $eventId ?: (string) Str::uuid();
        $resolvedUser = $user ?? $request?->user();

        $enhancedUserData = [];
        if ($this->config->isEnhancedConversionsEnabled()) {
            $mergedRaw = $this->userHasher->extractFromUser($resolvedUser, $rawUserData);
            $enhancedUserData = $this->ecommerceHelper->buildEnhancedUserData($mergedRaw);
        }

        if (! $skipBrowser && $this->config->isBrowserEnabled($resolvedUser, $request)) {
            if ($flashToBrowser) {
                $this->browserBag->flash($eventName, $params, $resolvedEventId, $adsKey, $enhancedUserData);
            } else {
                $this->browserBag->push($eventName, $params, $resolvedEventId, $adsKey, $enhancedUserData);
            }
        }

        return [
            'event_name' => $eventName,
            'event_id' => $resolvedEventId,
            'params' => $params,
            'ads_key' => $adsKey,
            'user_data' => $enhancedUserData,
        ];
    }

    /**
     * Dispatch a server-only event via GA4 Measurement Protocol (webhooks, cron renewals, admin COD delivery).
     *
     * @param  array<string, mixed>  $params
     */
    public function dispatchServerEvent(
        string $eventName,
        array $params = [],
        ?User $user = null,
        ?Request $request = null,
        bool $sync = false
    ): void {
        if (! $this->config->isMeasurementProtocolEnabled()) {
            return;
        }

        $context = $this->attribution->getAttributionContext($request);
        $clientId = $context['ga_client_id'] ?: ($user ? "555000.{$user->id}" : '555000.'.random_int(1000000, 9999999));

        $payload = [
            'client_id' => $clientId,
            'events' => [
                [
                    'name' => $eventName,
                    'params' => $params,
                ],
            ],
        ];

        if ($user && ! $user->is_admin) {
            $payload['user_id'] = 'hb_user_'.$user->id;
        }

        if ($sync) {
            SendGa4MeasurementEventJob::dispatchSync($payload);

            return;
        }

        SendGa4MeasurementEventJob::dispatch($payload)
            ->onConnection($this->config->getQueueConnection())
            ->afterCommit();
    }

    /**
     * Track an Order purchase for GA4 & Google Ads.
     *
     * @return array<string, mixed>|null
     */
    public function trackOrderPurchase(
        Order $order,
        ?Request $request = null,
        bool $flashToBrowser = true,
        bool $forceServerOnly = false,
        string $eventName = 'purchase'
    ): ?array {
        $eventId = 'ga_purchase_ord_'.$order->order_number;
        $params = $this->ecommerceHelper->buildOrderData($order);

        if ($eventName !== 'purchase') {
            $params['billing_period'] = $order->billing_period;
        }

        $rawUser = $this->userHasher->extractFromOrder($order);

        if ($forceServerOnly) {
            $this->dispatchServerEvent($eventName, $params, $order->user, $request);

            return [
                'event_name' => $eventName,
                'event_id' => $eventId,
                'params' => $params,
                'ads_key' => $eventName === 'purchase' ? 'purchase' : null,
                'user_data' => [],
            ];
        }

        return $this->dispatchBrowser(
            eventName: $eventName,
            params: $params,
            rawUserData: $rawUser,
            eventId: $eventId,
            request: $request,
            user: $order->user,
            flashToBrowser: $flashToBrowser,
            adsKey: $eventName === 'purchase' ? 'purchase' : null
        );
    }

    /**
     * Track recurring subscription billing order server-to-server via GA4 Measurement Protocol.
     */
    public function trackRecurringSubscriptionOrder(Order $order): ?array
    {
        return $this->trackOrderPurchase(
            order: $order,
            request: null,
            flashToBrowser: false,
            forceServerOnly: true,
            eventName: 'purchase'
        );
    }

    /**
     * Track 5-Year Membership activation (`subscribe` + optional `purchase`).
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

        $rawUser = $this->userHasher->extractFromUser($user, [
            'phone' => $address?->phone ?? $user->phone,
            'city' => $address?->city,
            'state' => $address?->state,
            'postal_code' => $address?->postal_code,
        ]);

        $membershipItem = [
            'item_id' => MetaProductCatalogHelper::MEMBERSHIP_CONTENT_ID,
            'item_name' => 'Blu Bliss 5-Year Sacred Membership',
            'item_brand' => GoogleEcommerceHelper::BRAND,
            'item_category' => 'Membership',
            'price' => $fee,
            'quantity' => 1,
        ];

        $this->dispatchBrowser(
            eventName: 'subscribe',
            params: [
                'currency' => GoogleEcommerceHelper::CURRENCY,
                'value' => $fee,
                'predicted_ltv' => $predictedLtv,
                'items' => [$membershipItem],
            ],
            rawUserData: $rawUser,
            eventId: 'ga_sub_mem_'.$membership->id,
            request: $request,
            user: $user,
            flashToBrowser: $flashToBrowser,
            adsKey: 'subscribe'
        );

        if ($includePurchase && $fee > 0) {
            $this->dispatchBrowser(
                eventName: 'purchase',
                params: [
                    'transaction_id' => $membership->resolved_invoice_number,
                    'currency' => GoogleEcommerceHelper::CURRENCY,
                    'value' => $fee,
                    'items' => [$membershipItem],
                ],
                rawUserData: $rawUser,
                eventId: 'ga_purchase_mem_'.$membership->id,
                request: $request,
                user: $user,
                flashToBrowser: $flashToBrowser,
                adsKey: 'purchase'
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
        $contentId = 'HB-WATER-'.(int) ($lead->package_id ?? 0);
        $totalPrice = round((float) $lead->total_price, 2);
        $quantity = max(1, (int) ($lead->quantity_count ?: 1));
        $unitPrice = round((float) ($lead->unit_price ?: $totalPrice), 2);

        $rawUser = [
            'email' => $lead->email,
            'phone' => $lead->mobile,
            'full_name' => $lead->name,
            'city' => $lead->delivery_city,
            'state' => $lead->delivery_state,
            'postal_code' => $lead->delivery_pincode,
            'country' => 'in',
        ];

        $item = [
            'item_id' => $contentId,
            'item_name' => $lead->package_name ?? 'Haridwar Kumbh 2027 Ganga Jal Collection',
            'item_brand' => GoogleEcommerceHelper::BRAND,
            'item_category' => 'Ganga Jal Collection',
            'price' => $unitPrice,
            'quantity' => $quantity,
        ];

        if (! $serverOnly) {
            $this->dispatchBrowser(
                eventName: 'generate_lead',
                params: [
                    'lead_type' => 'water_collection',
                    'currency' => GoogleEcommerceHelper::CURRENCY,
                    'value' => $totalPrice,
                    'items' => [$item],
                ],
                rawUserData: $rawUser,
                eventId: 'ga_lead_water_'.$lead->lead_number,
                request: $request,
                flashToBrowser: $flashToBrowser,
                adsKey: 'generate_lead'
            );
        }

        if ($trackPurchase && $totalPrice > 0) {
            $purchaseParams = [
                'transaction_id' => $lead->lead_number,
                'currency' => GoogleEcommerceHelper::CURRENCY,
                'value' => $totalPrice,
                'payment_type' => $lead->payment_method,
                'items' => [$item],
            ];

            if ($serverOnly) {
                $this->dispatchServerEvent('purchase', $purchaseParams, null, $request);

                return;
            }

            $this->dispatchBrowser(
                eventName: 'purchase',
                params: $purchaseParams,
                rawUserData: $rawUser,
                eventId: 'ga_purchase_water_'.$lead->lead_number,
                request: $request,
                flashToBrowser: $flashToBrowser,
                adsKey: 'purchase'
            );
        }
    }

    /**
     * Track Online Puja booking (`generate_lead` + `purchase` when paid).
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
        $contentId = 'HB-PUJA-'.(int) round($amount);
        $roundedAmount = round($amount, 2);

        $item = [
            'item_id' => $contentId,
            'item_name' => $packageName,
            'item_brand' => GoogleEcommerceHelper::BRAND,
            'item_category' => 'Online Puja',
            'price' => $roundedAmount,
            'quantity' => 1,
        ];

        $this->dispatchBrowser(
            eventName: 'generate_lead',
            params: [
                'lead_type' => 'online_puja',
                'currency' => GoogleEcommerceHelper::CURRENCY,
                'value' => $roundedAmount,
                'items' => [$item],
            ],
            rawUserData: $rawUserData,
            eventId: 'ga_lead_puja_'.$inquiry->id,
            request: $request,
            flashToBrowser: $flashToBrowser,
            adsKey: 'generate_lead'
        );

        if ($trackPurchase && $roundedAmount > 0) {
            $this->dispatchBrowser(
                eventName: 'purchase',
                params: [
                    'transaction_id' => 'PUJA-'.$inquiry->id,
                    'currency' => GoogleEcommerceHelper::CURRENCY,
                    'value' => $roundedAmount,
                    'payment_type' => $inquiry->payment_method,
                    'items' => [$item],
                ],
                rawUserData: $rawUserData,
                eventId: 'ga_purchase_puja_'.$inquiry->id,
                request: $request,
                flashToBrowser: $flashToBrowser,
                adsKey: 'purchase'
            );
        }
    }

    /**
     * Track Bulk Order Inquiry (`generate_lead`).
     *
     * @return array<string, mixed>
     */
    public function trackBulkInquiry(BulkOrderInquiry $inquiry, ?Request $request = null): array
    {
        $contentId = $inquiry->product_id ? ('HB-PROD-'.(int) $inquiry->product_id) : 'HB-BULK-INQUIRY';
        $isAjax = (bool) ($request && ($request->expectsJson() || $request->ajax() || $request->is('api/*')));

        return $this->dispatchBrowser(
            eventName: 'generate_lead',
            params: [
                'lead_type' => 'bulk_inquiry',
                'currency' => GoogleEcommerceHelper::CURRENCY,
                'items' => [
                    [
                        'item_id' => $contentId,
                        'item_name' => $inquiry->product_name,
                        'item_brand' => GoogleEcommerceHelper::BRAND,
                        'item_category' => 'Bulk Inquiry',
                        'quantity' => max(1, (int) $inquiry->quantity),
                    ],
                ],
            ],
            rawUserData: [
                'email' => $inquiry->email,
                'phone' => $inquiry->phone,
                'full_name' => $inquiry->name,
                'city' => $inquiry->city,
                'state' => $inquiry->state,
                'postal_code' => $inquiry->pincode,
                'country' => 'in',
            ],
            eventId: 'ga_lead_bulk_'.$inquiry->id,
            request: $request,
            flashToBrowser: ! $isAjax,
            adsKey: 'generate_lead',
            skipBrowser: $isAjax
        );
    }

    /**
     * Track Contact / Astrology inquiry (`generate_lead`).
     *
     * @return array<string, mixed>
     */
    public function trackContactInquiry(ContactInquiry $inquiry, ?Request $request = null, bool $flashToBrowser = true): array
    {
        return $this->dispatchBrowser(
            eventName: 'generate_lead',
            params: [
                'lead_type' => 'contact_inquiry',
                'subject' => $inquiry->subject,
            ],
            rawUserData: [
                'email' => $inquiry->email,
                'phone' => $inquiry->phone,
                'full_name' => $inquiry->name,
                'country' => 'in',
            ],
            eventId: 'ga_contact_inq_'.$inquiry->id,
            request: $request,
            flashToBrowser: $flashToBrowser,
            adsKey: 'contact'
        );
    }

    /**
     * Track new user registration (`sign_up`).
     */
    public function trackRegistration(User $user, string $method, ?Request $request = null, bool $flashToBrowser = true): void
    {
        $this->dispatchBrowser(
            eventName: 'sign_up',
            params: [
                'method' => $method,
            ],
            rawUserData: $this->userHasher->extractFromUser($user),
            eventId: 'ga_reg_user_'.$user->id,
            request: $request,
            user: $user,
            flashToBrowser: $flashToBrowser,
            adsKey: 'sign_up'
        );
    }

    /**
     * Validate GA4 Measurement Protocol connectivity using Google's `/debug/mp/collect` endpoint.
     *
     * @return array{success: bool, message: string, http_status: ?int}
     */
    public function sendDiagnosticMeasurementTest(?Request $request = null): array
    {
        $measurementId = $this->config->getGa4MeasurementId();
        $apiSecret = $this->config->getGa4ApiSecret();

        if (! $measurementId || ! $apiSecret) {
            return [
                'success' => false,
                'message' => 'Please configure both GA4 Measurement ID (G-...) and GA4 Measurement Protocol API Secret before running a diagnostic ping.',
                'http_status' => null,
            ];
        }

        if (! $this->config->isEnabled()) {
            return [
                'success' => false,
                'message' => 'Enable Google Analytics & Google Ads Tracking before sending a diagnostic ping.',
                'http_status' => null,
            ];
        }

        $context = $this->attribution->getAttributionContext($request);
        $clientId = $context['ga_client_id'] ?: '555000.1234567890';

        try {
            $response = Http::timeout(10)
                ->asJson()
                ->withQueryParameters([
                    'measurement_id' => $measurementId,
                    'api_secret' => $apiSecret,
                ])
                ->post('https://www.google-analytics.com/debug/mp/collect', [
                    'client_id' => $clientId,
                    'events' => [
                        [
                            'name' => 'diagnostic_ping',
                            'params' => [
                                'engagement_time_msec' => 1,
                                'debug_mode' => true,
                            ],
                        ],
                    ],
                ]);

            $json = $response->json() ?? [];
            $validationMessages = is_array($json) ? ($json['validationMessages'] ?? []) : [];

            if ($response->successful() && empty($validationMessages)) {
                return [
                    'success' => true,
                    'message' => "GA4 Measurement Protocol diagnostic validation passed for {$measurementId} (HTTP {$response->status()}).",
                    'http_status' => $response->status(),
                ];
            }

            $detail = ! empty($validationMessages)
                ? json_encode($validationMessages)
                : mb_substr($response->body(), 0, 500);

            return [
                'success' => false,
                'message' => 'GA4 Measurement Protocol validation returned issues: '.$detail,
                'http_status' => $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::channel('google_tracking')->error('Diagnostic GA4 MP test failed: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Network error communicating with Google Analytics Measurement Protocol: '.$e->getMessage(),
                'http_status' => null,
            ];
        }
    }
}
