<?php

namespace Tests\Feature;

use App\Jobs\SendMetaConversionEventJob;
use App\Models\BulkOrderInquiry;
use App\Models\Category;
use App\Models\ContactInquiry;
use App\Models\Membership;
use App\Models\MembershipSubscription;
use App\Models\MetaTrackingEvent;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\WaterCollectionLead;
use App\Models\WaterCollectionPackage;
use App\Services\Meta\MetaConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MetaPixelAndCapiTest extends TestCase
{
    use RefreshDatabase;

    private function enableMeta(array $overrides = []): void
    {
        $defaults = [
            'meta_pixel_enabled' => '1',
            'meta_pixel_id' => '123456789012345',
            'meta_capi_enabled' => '1',
            'meta_capi_access_token_encrypted' => encrypt('EAAB_test_capi_token_secret'),
            'meta_capi_pageview_enabled' => '0',
            'meta_exclude_admins' => '1',
            'meta_cod_purchase_trigger' => 'on_order_placed',
            'meta_recurring_event_mode' => 'purchase',
            'meta_consent_banner_enabled' => '0',
            'meta_test_event_code' => '',
            'meta_graph_api_version' => 'v22.0',
        ];

        foreach (array_merge($defaults, $overrides) as $key => $value) {
            SiteSetting::set($key, (string) $value);
        }

        app(MetaConfigService::class)->forgetCache();
    }

    private function createProduct(array $overrides = []): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'sacred-gangajal'],
            ['name' => 'Sacred Gangajal', 'is_active' => true]
        );

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Haridwar Pure Gangajal 500ml',
            'slug' => 'haridwar-pure-gangajal-500ml',
            'sku' => 'HB-GJ-500',
            'price' => 149.00,
            'stock' => 25,
            'is_active' => true,
            'short_description' => 'Pure sacred water from Har Ki Pauri.',
            'description' => 'Full description.',
        ], $overrides));
    }

    public function test_attribution_middleware_captures_fbclid_and_utms_and_persists_on_guest_order(): void
    {
        $this->enableMeta();
        SiteSetting::set('guest_checkout_enabled', '1');
        Queue::fake([SendMetaConversionEventJob::class]);

        $product = $this->createProduct();

        $landingResponse = $this->withUnencryptedCookie('_fbp', 'fb.1.1700000000.99887766')
            ->get('/?fbclid=IwAR_test_click_123&utm_source=meta&utm_medium=cpc&utm_campaign=kumbh_launch');

        $landingResponse->assertOk();
        $landingResponse->assertSee('connect.facebook.net/en_US/fbevents.js', false);
        $landingResponse->assertSee('"pixelId":"123456789012345"', false);

        $fbcCookie = collect($landingResponse->headers->getCookies())
            ->first(static fn ($cookie): bool => $cookie->getName() === '_fbc');

        $this->assertNotNull($fbcCookie);
        $this->assertMatchesRegularExpression('/^fb\.1\.\d+\.IwAR_test_click_123$/', (string) $fbcCookie->getValue());

        $this->post('/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.index'));

        $checkoutResponse = $this->withUnencryptedCookies([
            '_fbp' => 'fb.1.1700000000.99887766',
            '_fbc' => (string) $fbcCookie->getValue(),
        ])->post('/checkout', [
            'recipient_name' => 'Meera Sharma',
            'phone' => '+91 9811223344',
            'email' => 'meera.meta@example.com',
            'address_line1' => '12, Vrindavan Enclave',
            'city' => 'Mathura',
            'state' => 'Uttar Pradesh',
            'postal_code' => '281001',
            'payment_method' => 'cod',
            'create_account' => '0',
        ]);

        $order = Order::latest('id')->first();
        $this->assertNotNull($order);
        $checkoutResponse->assertRedirect(route('orders.show', $order->order_number));

        $expectedPurchaseEventId = 'purchase_ord_'.$order->order_number;
        $this->assertSame('fb.1.1700000000.99887766', $order->meta_fbp);
        $this->assertSame((string) $fbcCookie->getValue(), $order->meta_fbc);
        $this->assertSame('meta', $order->utm_source);
        $this->assertSame('cpc', $order->utm_medium);
        $this->assertSame('kumbh_launch', $order->utm_campaign);
        $this->assertSame($expectedPurchaseEventId, $order->meta_purchase_event_id);

        // Redirect confirmation page emits flashed Purchase with matching eventID once
        $confirmRes = $this->get(route('orders.show', $order->order_number));
        $confirmRes->assertOk();
        $confirmRes->assertSee('"event_name":"Purchase"', false);
        $confirmRes->assertSee('"event_id":"'.$expectedPurchaseEventId.'"', false);

        // Refreshing confirmation page does NOT re-emit the Purchase browser event
        $refreshRes = $this->get(route('orders.show', $order->order_number));
        $refreshRes->assertOk();
        $refreshRes->assertDontSee('"event_id":"'.$expectedPurchaseEventId.'"', false);

        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job) use ($expectedPurchaseEventId): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'Purchase'
                && ($job->eventPayload['event_id'] ?? null) === $expectedPurchaseEventId
                && ($job->eventPayload['user_data']['em'][0] ?? null) === hash('sha256', 'meera.meta@example.com')
                && ($job->eventPayload['user_data']['fbp'] ?? null) === 'fb.1.1700000000.99887766';
        });
    }

    public function test_storefront_search_view_content_ajax_add_to_cart_and_checkout_deduplicate_event_ids(): void
    {
        $this->enableMeta();
        Queue::fake([SendMetaConversionEventJob::class]);

        $customer = User::factory()->create([
            'is_admin' => false,
            'email' => 'devotee.shopper@example.com',
            'phone' => '9876543210',
        ]);
        Membership::create([
            'user_id' => $customer->id,
            'status' => 'active',
            'fee_paid' => 500.00,
            'validity_years' => 5,
            'starts_at' => now(),
            'expires_at' => now()->addYears(5),
            'terms_accepted' => true,
        ]);
        $product = $this->createProduct(['price' => 299.00]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '1 Litre Copper Pack',
            'sku' => 'HB-GJ-1L-COP',
            'price' => 499.00,
            'stock' => 10,
            'is_active' => true,
        ]);

        // Search
        $searchRes = $this->actingAs($customer)->get('/products?search=Gangajal');
        $searchRes->assertOk();
        $searchRes->assertSee('"event_name":"Search"', false);
        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'Search'
                && ($job->eventPayload['custom_data']['search_string'] ?? null) === 'Gangajal';
        });

        // ViewContent with variant
        $viewRes = $this->actingAs($customer)->get("/products/{$product->slug}?variant={$variant->id}");
        $viewRes->assertOk();
        $viewRes->assertSee('"event_name":"ViewContent"', false);
        $viewRes->assertSee('HB-VAR-'.$variant->id, false);
        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job) use ($variant): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'ViewContent'
                && ($job->eventPayload['custom_data']['content_ids'] ?? null) === ['HB-VAR-'.$variant->id];
        });

        // Ajax AddToCart returns exact shared event_id
        $cartRes = $this->actingAs($customer)->postJson('/cart/add', [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
        ]);
        $cartRes->assertOk();
        $cartEventId = $cartRes->json('meta_event.event_id');
        $this->assertNotEmpty($cartEventId);
        $cartRes->assertJsonPath('meta_event.event_name', 'AddToCart');
        $cartRes->assertJsonPath('meta_event.custom_data.content_ids.0', 'HB-VAR-'.$variant->id);

        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job) use ($cartEventId): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'AddToCart'
                && ($job->eventPayload['event_id'] ?? null) === $cartEventId;
        });

        // InitiateCheckout
        $checkoutRes = $this->actingAs($customer)->get('/checkout');
        $checkoutRes->assertOk();
        $checkoutRes->assertSee('"event_name":"InitiateCheckout"', false);
        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'InitiateCheckout'
                && ($job->eventPayload['custom_data']['num_items'] ?? null) === 2;
        });
    }

    public function test_cod_order_purchase_can_be_deferred_until_delivered_and_never_duplicates(): void
    {
        $this->enableMeta(['meta_cod_purchase_trigger' => 'on_delivered']);
        SiteSetting::set('guest_checkout_enabled', '1');
        Queue::fake([SendMetaConversionEventJob::class]);

        $admin = User::factory()->create(['is_admin' => true]);
        $product = $this->createProduct(['price' => 350.00]);

        $this->post('/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $this->post('/checkout', [
            'recipient_name' => 'Rohan Verma',
            'phone' => '+91 9811112222',
            'email' => 'rohan.cod@example.com',
            'address_line1' => 'Sector 18',
            'city' => 'Noida',
            'state' => 'Uttar Pradesh',
            'postal_code' => '201301',
            'payment_method' => 'cod',
            'create_account' => '0',
        ]);

        $order = Order::latest('id')->first();
        $this->assertNotNull($order);

        Queue::assertNotPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'Purchase';
        });

        // Admin marks order delivered -> triggers server-side Purchase
        $this->actingAs($admin)->post(route('admin.orders.status', $order), [
            'order_status' => 'delivered',
        ])->assertSessionHas('success');

        $expectedEventId = 'purchase_ord_'.$order->order_number;
        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job) use ($expectedEventId): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'Purchase'
                && ($job->eventPayload['event_id'] ?? null) === $expectedEventId;
        });

        // Re-submitting delivered does NOT queue a second Purchase event
        $this->actingAs($admin)->post(route('admin.orders.status', $order), [
            'order_status' => 'delivered',
        ])->assertSessionHas('success');

        $purchaseLogs = MetaTrackingEvent::where('event_id', $expectedEventId)->count();
        $this->assertSame(1, $purchaseLogs);
    }

    public function test_admin_users_and_admin_routes_are_excluded_from_storefront_tracking(): void
    {
        $this->enableMeta(['meta_exclude_admins' => '1']);
        Queue::fake([SendMetaConversionEventJob::class]);

        $admin = User::factory()->create(['is_admin' => true]);
        $product = $this->createProduct();

        $storeRes = $this->actingAs($admin)->get("/products/{$product->slug}");
        $storeRes->assertOk();
        $storeRes->assertDontSee('connect.facebook.net/en_US/fbevents.js', false);
        $storeRes->assertDontSee("fbq('init'", false);

        $beaconRes = $this->actingAs($admin)->postJson(route('meta.track'), [
            'event_name' => 'Contact',
            'event_id' => 'contact_admin_qa_1',
        ]);
        $beaconRes->assertOk()->assertJson([
            'tracked' => false,
            'reason' => 'excluded',
        ]);

        Queue::assertNothingPushed();

        // Admin routes never load Pixel even when exclude_admins is 0
        $this->enableMeta(['meta_exclude_admins' => '0']);
        $adminDash = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminDash->assertOk();
        $adminDash->assertDontSee('connect.facebook.net/en_US/fbevents.js', false);
    }

    public function test_public_beacon_rejects_high_value_conversion_events_and_accepts_allowed_micro_events(): void
    {
        $this->enableMeta();
        Queue::fake([SendMetaConversionEventJob::class]);

        $rejected = $this->postJson(route('meta.track'), [
            'event_name' => 'Purchase',
            'event_id' => 'fake_purchase_999',
            'custom_data' => ['value' => 9999, 'currency' => 'INR'],
        ]);
        $rejected->assertUnprocessable();
        $rejected->assertJsonValidationErrors(['event_name']);
        Queue::assertNothingPushed();

        $accepted = $this->postJson(route('meta.track'), [
            'event_name' => 'Contact',
            'event_id' => 'wa_click_1700001',
            'custom_data' => ['method' => 'whatsapp'],
        ]);
        $accepted->assertAccepted();
        $accepted->assertJson([
            'tracked' => true,
            'event_id' => 'wa_click_1700001',
        ]);

        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'Contact'
                && ($job->eventPayload['event_id'] ?? null) === 'wa_click_1700001'
                && ($job->eventPayload['custom_data']['method'] ?? null) === 'whatsapp';
        });
    }

    public function test_lead_puja_contact_and_registration_flows_queue_deduplicated_capi_events(): void
    {
        $this->enableMeta();
        Queue::fake([SendMetaConversionEventJob::class]);
        WaterCollectionPackage::seedDefaultPackagesIfEmpty();
        $package = WaterCollectionPackage::first();
        $product = $this->createProduct();

        // 1. Kumbh Water Collection Razorpay (Lead + Purchase)
        $this->post(route('water-collection.store'), [
            'name' => 'Amitabh Sharma',
            'mobile' => '+91 9876500001',
            'email' => 'amitabh.water@example.com',
            'delivery_address' => 'Villa 7, Green Glen',
            'delivery_city' => 'Bengaluru',
            'delivery_state' => 'Karnataka',
            'delivery_pincode' => '560103',
            'hotel_or_dharamshala' => 'Haridwar Heritage Hotel',
            'package_id' => $package->id,
            'quantity_count' => 1,
            'payment_method' => 'razorpay',
            'razorpay_payment_id' => 'pay_kmb_meta_1',
            'razorpay_order_id' => 'order_kmb_meta_1',
            'razorpay_signature' => 'sig_kmb_meta_1',
        ]);
        $lead = WaterCollectionLead::where('email', 'amitabh.water@example.com')->first();
        $this->assertNotNull($lead);

        Queue::assertPushed(SendMetaConversionEventJob::class, fn (SendMetaConversionEventJob $job): bool => ($job->eventPayload['event_name'] ?? null) === 'Lead'
            && ($job->eventPayload['event_id'] ?? null) === 'lead_water_'.$lead->lead_number);
        Queue::assertPushed(SendMetaConversionEventJob::class, fn (SendMetaConversionEventJob $job): bool => ($job->eventPayload['event_name'] ?? null) === 'Purchase'
            && ($job->eventPayload['event_id'] ?? null) === 'purchase_water_'.$lead->lead_number);

        // 2. Online Puja Booking (Schedule)
        $this->post(route('online-puja.book'), [
            'package' => 'पैकेज 1: मंगल उत्सव एवं आयुष्मान संकल्प पूजा (₹5,100/-)',
            'devotee_name' => 'Neha Tiwari',
            'gotra' => 'Bharadwaj',
            'puja_date' => now()->addDays(5)->format('Y-m-d'),
            'phone' => '+91 9811100022',
            'email' => 'neha.puja@example.com',
            'address_line' => 'Ashram Road',
            'city' => 'Haridwar',
            'state' => 'Uttarakhand',
            'pincode' => '249401',
            'terms_agreed' => '1',
        ]);
        $pujaInquiry = ContactInquiry::where('email', 'neha.puja@example.com')->first();
        $this->assertNotNull($pujaInquiry);
        Queue::assertPushed(SendMetaConversionEventJob::class, fn (SendMetaConversionEventJob $job): bool => ($job->eventPayload['event_name'] ?? null) === 'Schedule'
            && ($job->eventPayload['event_id'] ?? null) === 'schedule_puja_'.$pujaInquiry->id);

        // 3. Bulk Inquiry (Lead)
        $bulkRes = $this->postJson('/api/bulk-inquiry', [
            'name' => 'Temple Trust',
            'email' => 'trust.bulk@example.com',
            'phone' => '+91 7042482555',
            'product_id' => $product->id,
            'quantity' => 150,
            'address' => 'Kankhal Ghat',
            'city' => 'Haridwar',
            'state' => 'Uttarakhand',
            'pincode' => '249408',
        ]);
        $bulkRes->assertCreated();
        $bulk = BulkOrderInquiry::where('email', 'trust.bulk@example.com')->first();
        $this->assertNotNull($bulk);
        $bulkRes->assertJsonPath('meta_event.event_id', 'lead_bulk_'.$bulk->id);
        Queue::assertPushed(SendMetaConversionEventJob::class, fn (SendMetaConversionEventJob $job): bool => ($job->eventPayload['event_name'] ?? null) === 'Lead'
            && ($job->eventPayload['event_id'] ?? null) === 'lead_bulk_'.$bulk->id);

        // 4. Contact Form (Contact)
        $this->post('/contact', [
            'name' => 'Karan Mehta',
            'email' => 'karan.contact@example.com',
            'phone' => '+91 9898989898',
            'subject' => 'Purity Verification',
            'message' => 'Please share sourcing certificate.',
        ])->assertSessionHas('success');
        $contact = ContactInquiry::where('email', 'karan.contact@example.com')->first();
        Queue::assertPushed(SendMetaConversionEventJob::class, fn (SendMetaConversionEventJob $job): bool => ($job->eventPayload['event_name'] ?? null) === 'Contact'
            && ($job->eventPayload['event_id'] ?? null) === 'contact_inq_'.$contact->id);

        // 5. Registration (CompleteRegistration)
        $this->post('/register', [
            'name' => 'Priya Nair',
            'email' => 'priya.register@example.com',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ]);
        $registeredUser = User::where('email', 'priya.register@example.com')->first();
        $this->assertNotNull($registeredUser);
        Queue::assertPushed(SendMetaConversionEventJob::class, fn (SendMetaConversionEventJob $job): bool => ($job->eventPayload['event_name'] ?? null) === 'CompleteRegistration'
            && ($job->eventPayload['event_id'] ?? null) === 'reg_user_'.$registeredUser->id);
    }

    public function test_recurring_subscription_webhook_respects_recurring_event_mode_policy(): void
    {
        $product = $this->createProduct();
        $user = User::factory()->create(['email' => 'subscriber@example.com']);
        $membership = Membership::create([
            'user_id' => $user->id,
            'status' => 'active',
            'fee_paid' => 500.00,
            'validity_years' => 5,
            'starts_at' => now(),
            'expires_at' => now()->addYears(5),
            'terms_accepted' => true,
        ]);
        $sub = MembershipSubscription::create([
            'user_id' => $user->id,
            'membership_id' => $membership->id,
            'product_id' => $product->id,
            'status' => 'active',
            'billing_interval_days' => 30,
            'billing_amount' => 199.00,
            'next_billing_date' => now()->addDays(30),
            'last_billed_at' => now(),
            'razorpay_subscription_id' => 'sub_meta_webhook_1',
            'shipping_address' => [
                'recipient_name' => $user->name,
                'phone' => '9876543210',
                'address_line1' => 'Ghat Road',
                'city' => 'Haridwar',
                'state' => 'Uttarakhand',
                'postal_code' => '249401',
                'country' => 'India',
            ],
        ]);

        // Custom mode dispatches SubscriptionRenewal
        $this->enableMeta(['meta_recurring_event_mode' => 'custom']);
        Queue::fake([SendMetaConversionEventJob::class]);

        $payload = [
            'event' => 'subscription.charged',
            'payload' => [
                'subscription' => ['entity' => ['id' => 'sub_meta_webhook_1', 'status' => 'active']],
                'payment' => ['entity' => ['id' => 'pay_recur_meta_1', 'amount' => 19900, 'subscription_id' => 'sub_meta_webhook_1', 'status' => 'captured']],
            ],
        ];
        $raw = (string) json_encode($payload);
        $sig = hash_hmac('sha256', $raw, (string) config('services.razorpay.webhook_secret', 'dummy_webhook_secret'));

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertOk();

        Queue::assertPushed(SendMetaConversionEventJob::class, function (SendMetaConversionEventJob $job): bool {
            return ($job->eventPayload['event_name'] ?? null) === 'SubscriptionRenewal'
                && ($job->eventPayload['action_source'] ?? null) === 'system_generated';
        });

        // Disabled mode suppresses CAPI dispatch
        $this->enableMeta(['meta_recurring_event_mode' => 'disabled']);
        Queue::fake([SendMetaConversionEventJob::class]);

        $payload2 = [
            'event' => 'subscription.charged',
            'payload' => [
                'subscription' => ['entity' => ['id' => 'sub_meta_webhook_1', 'status' => 'active']],
                'payment' => ['entity' => ['id' => 'pay_recur_meta_2', 'amount' => 19900, 'subscription_id' => 'sub_meta_webhook_1', 'status' => 'captured']],
            ],
        ];
        $raw2 = (string) json_encode($payload2);
        $sig2 = hash_hmac('sha256', $raw2, (string) config('services.razorpay.webhook_secret', 'dummy_webhook_secret'));

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig2,
            'CONTENT_TYPE' => 'application/json',
        ], $raw2)->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_capi_job_sends_to_meta_graph_api_handles_failure_and_allows_admin_retry(): void
    {
        $this->enableMeta(['meta_test_event_code' => 'TEST98765']);
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Invalid OAuth access token.']], 400)
                ->push(['events_received' => 1, 'fbtrace_id' => 'FB_TRACE_RECOVERED'], 200),
        ]);

        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['email' => 'retry.user@example.com', 'phone' => '9876501234']);

        $eventRecord = MetaTrackingEvent::create([
            'event_id' => 'evt_retry_case_1',
            'event_name' => 'CompleteRegistration',
            'action_source' => 'website',
            'event_time' => now()->timestamp,
            'event_source_url' => 'https://example.com/register',
            'user_data_keys' => ['em', 'ph'],
            'custom_data' => ['registration_method' => 'email'],
            'trackable_type' => User::class,
            'trackable_id' => $user->id,
            'status' => 'pending',
        ]);

        $job = new SendMetaConversionEventJob($eventRecord->id, [
            'event_name' => 'CompleteRegistration',
            'event_time' => $eventRecord->event_time,
            'event_id' => 'evt_retry_case_1',
            'action_source' => 'website',
            'event_source_url' => 'https://example.com/register',
            'user_data' => ['em' => [hash('sha256', 'retry.user@example.com')]],
            'custom_data' => ['registration_method' => 'email'],
        ]);

        $job->handle(app(MetaConfigService::class));

        $eventRecord->refresh();
        $this->assertSame('failed', $eventRecord->status);
        $this->assertSame(1, $eventRecord->attempts);
        $this->assertSame('Invalid OAuth access token.', $eventRecord->error_message);

        // Admin retries via monitor endpoint -> succeeds
        $retryRes = $this->actingAs($admin)->post(route('admin.meta-tracking.retry', $eventRecord));
        $retryRes->assertSessionHas('success');

        $eventRecord->refresh();
        $this->assertSame('sent', $eventRecord->status);
        $this->assertSame(2, $eventRecord->attempts);
        $this->assertSame('FB_TRACE_RECOVERED', $eventRecord->fbtrace_id);
        $this->assertNull($eventRecord->error_message);

        // Monitor page renders log
        $monitorRes = $this->actingAs($admin)->get(route('admin.meta-tracking.index'));
        $monitorRes->assertOk();
        $monitorRes->assertSee('evt_retry_case_1');
        $monitorRes->assertSee('FB_TRACE_RECOVERED');
    }

    public function test_admin_settings_saves_encrypted_token_preserves_backward_compatibility_and_tests_capi(): void
    {
        $this->enableMeta();
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'events_received' => 1,
                'fbtrace_id' => 'FB_DIAG_PING_OK',
            ], 200),
        ]);

        $admin = User::factory()->create(['is_admin' => true]);

        // Legacy settings submission WITHOUT meta_settings_present preserves Meta config
        $legacyRes = $this->actingAs($admin)->post(route('admin.settings.update'), [
            'membership_fee' => 500,
            'membership_validity_years' => 5,
            'shipping_charge' => 149,
            'support_phone' => '+91 7042482555',
            'support_email' => 'sales@haridwarbliss.com',
            'ghat_location_default' => 'Har Ki Pauri, Haridwar',
        ]);
        $legacyRes->assertSessionHas('success');
        $this->assertSame('123456789012345', app(MetaConfigService::class)->getPixelId());

        // Full submission WITH meta_settings_present updates Pixel ID & encrypts new token
        $fullRes = $this->actingAs($admin)->post(route('admin.settings.update'), [
            'membership_fee' => 500,
            'membership_validity_years' => 5,
            'shipping_charge' => 149,
            'support_phone' => '+91 7042482555',
            'support_email' => 'sales@haridwarbliss.com',
            'ghat_location_default' => 'Har Ki Pauri, Haridwar',
            'meta_settings_present' => '1',
            'meta_pixel_enabled' => '1',
            'meta_pixel_id' => '999888777666555',
            'meta_capi_enabled' => '1',
            'meta_capi_access_token' => 'EAAB_new_rotated_token',
            'meta_graph_api_version' => 'v22.0',
            'meta_exclude_admins' => '1',
            'meta_cod_purchase_trigger' => 'on_delivered',
            'meta_recurring_event_mode' => 'custom',
        ]);
        $fullRes->assertSessionHas('success');

        $config = app(MetaConfigService::class);
        $this->assertSame('999888777666555', $config->getPixelId());
        $this->assertSame('EAAB_new_rotated_token', $config->getAccessToken());
        $this->assertSame('on_delivered', $config->getCodPurchaseTrigger());
        $this->assertSame('custom', $config->getRecurringEventMode());

        // Token is never leaked in plaintext inside settings HTML
        $settingsPage = $this->actingAs($admin)->get(route('admin.settings.index'));
        $settingsPage->assertOk();
        $settingsPage->assertDontSee('EAAB_new_rotated_token');
        $settingsPage->assertSee('Encrypted in DB');

        // Diagnostic CAPI ping succeeds
        $pingRes = $this->actingAs($admin)->post(route('admin.settings.metaTest'));
        $pingRes->assertSessionHas('success');
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'https://graph.facebook.com/v22.0/999888777666555/events'));
    }

    public function test_catalog_xml_feed_renders_active_products_variants_and_invalidates_on_save(): void
    {
        $active = $this->createProduct([
            'name' => 'Sacred Gangajal Brass Bottle',
            'slug' => 'sacred-brass',
            'price' => 599.00,
            'stock' => 15,
            'is_active' => true,
        ]);

        $variantProduct = $this->createProduct([
            'name' => 'Pure Haridwar Kalash',
            'slug' => 'pure-kalash',
            'sku' => 'HB-KAL',
            'price' => 399.00,
            'stock' => 20,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $variantProduct->id,
            'name' => '2 Litre',
            'sku' => 'HB-KAL-2L',
            'price' => 450.00,
            'stock' => 8,
            'is_active' => true,
        ]);

        $inactive = $this->createProduct([
            'name' => 'Retired Legacy Item',
            'slug' => 'retired-item',
            'sku' => 'HB-OLD',
            'price' => 99.00,
            'stock' => 5,
            'is_active' => false,
        ]);

        $feed = $this->get(route('feeds.meta-catalog'));
        $feed->assertOk();
        $feed->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $feed->assertSee('<g:id>HB-PROD-'.$active->id.'</g:id>', false);
        $feed->assertSee('<g:id>HB-VAR-'.$variant->id.'</g:id>', false);
        $feed->assertSee('<g:item_group_id>HB-PROD-'.$variantProduct->id.'</g:item_group_id>', false);
        $feed->assertDontSee('Retired Legacy Item');

        // Updating product invalidates feed cache
        $active->update(['name' => 'Consecrated Brass Vessel Renamed']);

        $updatedFeed = $this->get(route('feeds.meta-catalog'));
        $updatedFeed->assertOk();
        $updatedFeed->assertSee('Consecrated Brass Vessel Renamed');
    }

    public function test_cookie_consent_banner_gates_browser_pixel_until_accepted(): void
    {
        $this->enableMeta(['meta_consent_banner_enabled' => '1']);

        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('Privacy &amp; Cookie Preferences', false);
        $res->assertSee('"consentRequired":true', false);
        $res->assertSee('"consentGranted":false', false);
        $res->assertSee("fbq('consent', 'revoke')", false);

        $acceptedRes = $this->withUnencryptedCookie('hb_cookie_consent', 'accepted')->get('/');
        $acceptedRes->assertOk();
        $acceptedRes->assertDontSee('Privacy &amp; Cookie Preferences', false);
        $acceptedRes->assertSee('"consentGranted":true', false);
        $acceptedRes->assertSee("fbq('consent', 'grant')", false);
    }
}
