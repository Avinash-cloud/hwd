<?php

namespace Tests\Feature;

use App\Jobs\SendGa4MeasurementEventJob;
use App\Models\Category;
use App\Models\MembershipSubscription;
use App\Models\Order;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\WaterCollectionPackage;
use App\Services\Google\GoogleConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GoogleAnalyticsAndAdsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $overrides
     */
    private function enableGoogle(array $overrides = []): void
    {
        $defaults = [
            'google_tracking_enabled' => '1',
            'google_tag_id' => 'GTM-MV7NX352',
            'google_ga4_measurement_id' => '',
            'google_ga4_api_secret_encrypted' => '',
            'google_ads_conversion_id' => '',
            'google_ads_purchase_label' => '',
            'google_ads_begin_checkout_label' => '',
            'google_ads_add_to_cart_label' => '',
            'google_ads_lead_label' => '',
            'google_ads_signup_label' => '',
            'google_ads_subscribe_label' => '',
            'google_ads_contact_label' => '',
            'google_enhanced_conversions_enabled' => '1',
            'google_exclude_admins' => '1',
            'google_cod_purchase_trigger' => 'on_order_placed',
            'google_consent_banner_enabled' => '0',
            'google_tracking_debug_logging' => '0',
        ];

        foreach (array_merge($defaults, $overrides) as $key => $value) {
            SiteSetting::set($key, (string) $value);
        }

        app(GoogleConfigService::class)->forgetCache();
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

    public function test_gtm_tag_renders_on_storefront_and_captures_gclid_cookie(): void
    {
        $this->enableGoogle();

        $response = $this->get('/?gclid=EAIaIQobChMI_test_click_123&gbraid=gbraid_abc');

        $response->assertOk();
        $response->assertSee('https://www.googletagmanager.com/gtm.js?id=GTM-MV7NX352', false);
        $response->assertSee("gtag('js', new Date());", false);
        $response->assertSee('https://www.googletagmanager.com/ns.html?id=GTM-MV7NX352', false);
        $response->assertSee('"tagId":"GTM-MV7NX352"', false);

        $gclidCookie = collect($response->headers->getCookies())
            ->first(static fn ($cookie): bool => $cookie->getName() === 'hb_gclid');

        $this->assertNotNull($gclidCookie);
        $this->assertSame('EAIaIQobChMI_test_click_123', (string) $gclidCookie->getValue());
    }

    public function test_admins_are_excluded_from_google_tracking_when_configured(): void
    {
        $this->enableGoogle(['google_exclude_admins' => '1']);

        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get('/')
            ->assertOk()
            ->assertDontSee('googletagmanager.com/gtm.js?id=GTM-MV7NX352', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertDontSee('__GOOGLE_TRACKING_CONFIG__', false);
    }

    public function test_ecommerce_funnel_emits_ga4_events_and_flashes_purchase_once(): void
    {
        $this->enableGoogle([
            'google_ads_conversion_id' => 'AW-987654321',
            'google_ads_purchase_label' => 'pur_lbl_123',
            'google_ads_begin_checkout_label' => 'chk_lbl_456',
            'google_ads_add_to_cart_label' => 'atc_lbl_789',
        ]);
        SiteSetting::set('guest_checkout_enabled', '1');

        $product = $this->createProduct();

        // 1. Catalog listing -> view_item_list
        $catalogRes = $this->get(route('products.index'));
        $catalogRes->assertOk();
        $catalogRes->assertSee('"event_name":"view_item_list"', false);
        $catalogRes->assertSee('HB-PROD-'.$product->id, false);

        // 2. Search -> search
        $searchRes = $this->get(route('products.index', ['search' => 'Gangajal']));
        $searchRes->assertOk();
        $searchRes->assertSee('"event_name":"search"', false);
        $searchRes->assertSee('"search_term":"Gangajal"', false);

        // 3. Product detail -> view_item
        $pdpRes = $this->get(route('products.show', $product->slug));
        $pdpRes->assertOk();
        $pdpRes->assertSee('"event_name":"view_item"', false);

        // 4. AJAX Add to Cart -> google_event payload
        $ajaxCartRes = $this->postJson(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
        $ajaxCartRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('google_event.event_name', 'add_to_cart')
            ->assertJsonPath('google_event.ads_key', 'add_to_cart')
            ->assertJsonPath('google_event.params.currency', 'INR')
            ->assertJsonPath('google_event.params.items.0.item_id', 'HB-PROD-'.$product->id)
            ->assertJsonPath('google_event.params.items.0.quantity', 2);

        // 5. Cart page -> view_cart
        $cartRes = $this->get(route('cart.index'));
        $cartRes->assertOk();
        $cartRes->assertSee('"event_name":"view_cart"', false);

        // 6. Checkout page -> begin_checkout
        $checkoutPageRes = $this->get(route('checkout.index'));
        $checkoutPageRes->assertOk();
        $checkoutPageRes->assertSee('"event_name":"begin_checkout"', false);
        $checkoutPageRes->assertSee('"ads_key":"begin_checkout"', false);

        // 7. Place COD order -> flashes add_payment_info & purchase with hashed Enhanced Conversions user_data
        $orderPostRes = $this->post('/checkout', [
            'recipient_name' => 'Aarav Mishra',
            'phone' => '9811223344',
            'email' => 'Aarav.Sharma@example.com',
            'address_line1' => '21, Har Ki Pauri Road',
            'city' => 'Haridwar',
            'state' => 'Uttarakhand',
            'postal_code' => '249401',
            'payment_method' => 'cod',
            'create_account' => '0',
        ]);

        $order = Order::latest('id')->first();
        $this->assertNotNull($order);
        $orderPostRes->assertRedirect(route('orders.show', $order->order_number));

        $confirmRes = $this->get(route('orders.show', $order->order_number));
        $confirmRes->assertOk();
        $confirmRes->assertSee('"event_name":"add_payment_info"', false);
        $confirmRes->assertSee('"event_name":"purchase"', false);
        $confirmRes->assertSee('"transaction_id":"'.$order->order_number.'"', false);
        $confirmRes->assertSee(hash('sha256', 'aarav.sharma@example.com'), false);
        $confirmRes->assertSee(hash('sha256', '+919811223344'), false);

        // Refreshing confirmation page does not re-emit flashed purchase
        $refreshRes = $this->get(route('orders.show', $order->order_number));
        $refreshRes->assertOk();
        $refreshRes->assertDontSee('"transaction_id":"'.$order->order_number.'"', false);
    }

    public function test_lead_signup_puja_water_and_membership_events_are_dispatched(): void
    {
        $this->enableGoogle();
        $product = $this->createProduct();

        // Registration -> sign_up
        $regRes = $this->post('/register', [
            'name' => 'Priya Joshi',
            'email' => 'priya.google@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $regRes->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('"event_name":"sign_up"', false)
            ->assertSee('"method":"email"', false);

        // Bulk Inquiry AJAX -> generate_lead
        $bulkRes = $this->postJson(route('bulk-inquiry.store'), [
            'name' => 'Temple Trust',
            'phone' => '9876543210',
            'email' => 'trust@example.com',
            'product_id' => $product->id,
            'quantity' => 50,
        ]);
        $bulkRes->assertCreated()
            ->assertJsonPath('google_event.event_name', 'generate_lead')
            ->assertJsonPath('google_event.ads_key', 'generate_lead')
            ->assertJsonPath('google_event.params.lead_type', 'bulk_inquiry');

        // Contact Inquiry -> generate_lead (contact)
        $this->post(route('contact.submit'), [
            'name' => 'Rohan Verma',
            'email' => 'rohan@example.com',
            'phone' => '9811112222',
            'subject' => 'Puja Consultation',
            'message' => 'Looking for auspicious dates.',
        ])->assertRedirect();

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('"event_name":"generate_lead"', false)
            ->assertSee('"lead_type":"contact_inquiry"', false);

        // Kumbh Water Collection -> generate_lead + purchase
        $package = WaterCollectionPackage::create([
            'name' => '10 Litre Brass Kalash',
            'quantity_litres' => 10,
            'unit' => 'Litres',
            'price' => 1100.00,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $waterRes = $this->post(route('water-collection.store'), [
            'name' => 'Ananya Gupta',
            'mobile' => '9822334455',
            'email' => 'ananya@example.com',
            'delivery_address' => '108 Ganga Nagar',
            'hotel_or_dharamshala' => 'Ganga Ashram',
            'package_id' => $package->id,
            'quantity_count' => 1,
            'payment_method' => 'cod',
        ]);
        $waterRes->assertRedirect();
        $confirmUrl = $waterRes->headers->get('Location');
        $this->get($confirmUrl)
            ->assertOk()
            ->assertSee('"lead_type":"water_collection"', false)
            ->assertSee('"event_name":"purchase"', false);

        // Membership page -> view_item
        $this->get(route('membership.join'))
            ->assertOk()
            ->assertSee('"event_name":"view_item"', false)
            ->assertSee('HB-MEM-5YR', false);

        // Membership Razorpay order -> begin_checkout
        $memOrderRes = $this->postJson(route('membership.razorpay.order'));
        $memOrderRes->assertOk()
            ->assertJsonPath('google_event.event_name', 'begin_checkout')
            ->assertJsonPath('google_event.params.items.0.item_id', 'HB-MEM-5YR');

        $this->assertSame(0, MembershipSubscription::count());
    }

    public function test_consent_mode_v2_respects_cookie_status(): void
    {
        $this->enableGoogle(['google_consent_banner_enabled' => '1']);

        $deniedRes = $this->get('/');
        $deniedRes->assertOk();
        $deniedRes->assertSee("gtag('consent', 'default'", false);
        $deniedRes->assertSee("ad_storage: 'denied'", false);
        $deniedRes->assertSee("analytics_storage: 'denied'", false);

        $acceptedRes = $this->withUnencryptedCookie('hb_cookie_consent', 'accepted')->get('/');
        $acceptedRes->assertOk();
        $acceptedRes->assertSee("ad_storage: 'granted'", false);
        $acceptedRes->assertSee("analytics_storage: 'granted'", false);
    }

    public function test_admin_can_save_google_settings_and_validate_measurement_protocol(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->post(route('admin.settings.update'), [
                'membership_fee' => '500',
                'membership_validity_years' => '5',
                'shipping_charge' => '149',
                'member_shipping_charge' => '0',
                'support_phone' => '+91 7042482555',
                'support_email' => 'sales@haridwarbliss.com',
                'ghat_location_default' => 'Har Ki Pauri, Haridwar',
                'google_settings_present' => '1',
                'google_tracking_enabled' => '1',
                'google_tag_id' => 'GTM-MV7NX352',
                'google_ga4_measurement_id' => 'G-TEST123456',
                'google_ga4_api_secret' => 'secret_mp_xyz',
                'google_ads_conversion_id' => 'AW-112233445',
                'google_ads_purchase_label' => 'lbl_purchase',
                'google_enhanced_conversions_enabled' => '1',
                'google_exclude_admins' => '1',
                'google_cod_purchase_trigger' => 'on_delivered',
            ])
            ->assertRedirect();

        $config = app(GoogleConfigService::class);
        $this->assertTrue($config->isEnabled());
        $this->assertSame('GTM-MV7NX352', $config->getTagId());
        $this->assertSame('G-TEST123456', $config->getGa4MeasurementId());
        $this->assertSame('AW-112233445/lbl_purchase', $config->getAdsSendTo('purchase'));
        $this->assertSame('on_delivered', $config->getCodPurchaseTrigger());

        Http::fake([
            'https://www.google-analytics.com/debug/mp/collect*' => Http::response(['validationMessages' => []], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.settings.googleTest'))
            ->assertRedirect()
            ->assertSessionHas('success');

        // COD order marked delivered queues GA4 Measurement Protocol event
        Queue::fake([SendGa4MeasurementEventJob::class]);
        $order = Order::create([
            'order_number' => 'HB-ORD-TEST-MP-1',
            'qr_token' => 'HB-QR-TEST-MP-1',
            'subtotal' => 299,
            'discount_amount' => 0,
            'coupon_discount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 299,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'new',
            'shipping_address' => [
                'recipient_name' => 'Devotee Test',
                'phone' => '9876543210',
                'email' => 'devotee@example.com',
                'city' => 'Haridwar',
                'state' => 'Uttarakhand',
                'postal_code' => '249401',
                'country' => 'India',
            ],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.status', $order), [
                'order_status' => 'delivered',
            ])
            ->assertRedirect();

        Queue::assertPushed(SendGa4MeasurementEventJob::class, function (SendGa4MeasurementEventJob $job): bool {
            return ($job->payload['events'][0]['name'] ?? null) === 'purchase'
                && ($job->payload['events'][0]['params']['transaction_id'] ?? null) === 'HB-ORD-TEST-MP-1';
        });
    }
}
