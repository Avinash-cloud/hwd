<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\Google\GoogleConfigService;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        protected MetaConfigService $metaConfig,
        protected GoogleConfigService $googleConfig
    ) {}

    public function index(): View
    {
        $meta = $this->metaConfig->getSettings();
        $google = $this->googleConfig->getSettings();

        $settings = [
            'membership_fee' => SiteSetting::get('membership_fee', '500'),
            'membership_validity_years' => SiteSetting::get('membership_validity_years', '5'),
            'shipping_charge' => SiteSetting::get('shipping_charge', '149'),
            'member_shipping_charge' => SiteSetting::get('member_shipping_charge', '0'),
            'free_first_bottle_enabled' => SiteSetting::get('free_first_bottle_enabled', '1'),
            'guest_checkout_enabled' => SiteSetting::get('guest_checkout_enabled', '0'),
            'support_phone' => SiteSetting::get('support_phone', '+91 7042482555'),
            'support_email' => SiteSetting::get('support_email', 'sales@haridwarbliss.com'),
            'ghat_location_default' => SiteSetting::get('ghat_location_default', 'Sacred Ganga Ghat, Haridwar, Uttarakhand'),
            'meta_pixel_enabled' => $meta['pixel_enabled'] ? '1' : '0',
            'meta_pixel_id' => $meta['pixel_id'] ?? '',
            'meta_capi_enabled' => $meta['capi_enabled'] ? '1' : '0',
            'meta_has_token' => $this->metaConfig->hasAccessToken(),
            'meta_has_db_token' => $meta['has_db_token'],
            'meta_test_event_code' => $meta['test_event_code'] ?? '',
            'meta_graph_api_version' => $meta['graph_api_version'],
            'meta_capi_pageview_enabled' => $meta['capi_pageview_enabled'] ? '1' : '0',
            'meta_exclude_admins' => $meta['exclude_admins'] ? '1' : '0',
            'meta_cod_purchase_trigger' => $meta['cod_purchase_trigger'],
            'meta_recurring_event_mode' => $meta['recurring_event_mode'],
            'meta_consent_banner_enabled' => $meta['consent_banner_enabled'] ? '1' : '0',
            'meta_debug_logging' => $meta['debug_logging'] ? '1' : '0',
            'google_tracking_enabled' => $google['enabled'] ? '1' : '0',
            'google_tag_id' => $google['tag_id'] ?? '',
            'google_ga4_measurement_id' => $google['ga4_measurement_id'] ?? '',
            'google_has_api_secret' => $this->googleConfig->hasGa4ApiSecret(),
            'google_has_db_api_secret' => $google['has_db_api_secret'],
            'google_ads_conversion_id' => $google['ads_conversion_id'] ?? '',
            'google_ads_purchase_label' => $google['ads_labels']['purchase'] ?? '',
            'google_ads_begin_checkout_label' => $google['ads_labels']['begin_checkout'] ?? '',
            'google_ads_add_to_cart_label' => $google['ads_labels']['add_to_cart'] ?? '',
            'google_ads_lead_label' => $google['ads_labels']['generate_lead'] ?? '',
            'google_ads_signup_label' => $google['ads_labels']['sign_up'] ?? '',
            'google_ads_subscribe_label' => $google['ads_labels']['subscribe'] ?? '',
            'google_ads_contact_label' => $google['ads_labels']['contact'] ?? '',
            'google_enhanced_conversions_enabled' => $google['enhanced_conversions_enabled'] ? '1' : '0',
            'google_exclude_admins' => $google['exclude_admins'] ? '1' : '0',
            'google_cod_purchase_trigger' => $google['cod_purchase_trigger'],
            'google_consent_banner_enabled' => $google['consent_banner_enabled'] ? '1' : '0',
            'google_tracking_debug_logging' => $google['debug_logging'] ? '1' : '0',
        ];

        return view('admin.settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'membership_fee' => 'required|numeric|min:1',
            'membership_validity_years' => 'required|integer|min:1|max:20',
            'shipping_charge' => 'required|numeric|min:0',
            'member_shipping_charge' => 'nullable|numeric|min:0',
            'free_first_bottle_enabled' => 'nullable|boolean',
            'guest_checkout_enabled' => 'nullable|boolean',
            'support_phone' => 'required|string|max:50',
            'support_email' => 'required|email|max:100',
            'ghat_location_default' => 'required|string|max:255',
            'meta_pixel_enabled' => 'nullable|boolean',
            'meta_pixel_id' => 'nullable|string|max:50|regex:/^[0-9]*$/',
            'meta_capi_enabled' => 'nullable|boolean',
            'meta_capi_access_token' => 'nullable|string|max:1000',
            'clear_meta_capi_access_token' => 'nullable|boolean',
            'meta_test_event_code' => 'nullable|string|max:50',
            'meta_graph_api_version' => 'nullable|string|max:20',
            'meta_capi_pageview_enabled' => 'nullable|boolean',
            'meta_exclude_admins' => 'nullable|boolean',
            'meta_cod_purchase_trigger' => 'nullable|in:on_order_placed,on_delivered',
            'meta_recurring_event_mode' => 'nullable|in:purchase,custom,disabled',
            'meta_consent_banner_enabled' => 'nullable|boolean',
            'meta_debug_logging' => 'nullable|boolean',
            'google_tracking_enabled' => 'nullable|boolean',
            'google_tag_id' => ['nullable', 'string', 'max:50', 'regex:/^$|^(GTM|G|AW|GT)-[A-Z0-9-]+$/i'],
            'google_ga4_measurement_id' => ['nullable', 'string', 'max:50', 'regex:/^$|^G-[A-Z0-9]+$/i'],
            'google_ga4_api_secret' => 'nullable|string|max:255',
            'clear_google_ga4_api_secret' => 'nullable|boolean',
            'google_ads_conversion_id' => ['nullable', 'string', 'max:50', 'regex:/^$|^AW-[0-9]+$/i'],
            'google_ads_purchase_label' => 'nullable|string|max:100',
            'google_ads_begin_checkout_label' => 'nullable|string|max:100',
            'google_ads_add_to_cart_label' => 'nullable|string|max:100',
            'google_ads_lead_label' => 'nullable|string|max:100',
            'google_ads_signup_label' => 'nullable|string|max:100',
            'google_ads_subscribe_label' => 'nullable|string|max:100',
            'google_ads_contact_label' => 'nullable|string|max:100',
            'google_enhanced_conversions_enabled' => 'nullable|boolean',
            'google_exclude_admins' => 'nullable|boolean',
            'google_cod_purchase_trigger' => 'nullable|in:on_order_placed,on_delivered',
            'google_consent_banner_enabled' => 'nullable|boolean',
            'google_tracking_debug_logging' => 'nullable|boolean',
        ]);

        SiteSetting::set('membership_fee', $validated['membership_fee']);
        SiteSetting::set('membership_validity_years', $validated['membership_validity_years']);
        SiteSetting::set('shipping_charge', $validated['shipping_charge']);
        if ($request->has('member_shipping_charge')) {
            $memberShipping = $request->input('member_shipping_charge');
            SiteSetting::set('member_shipping_charge', ($memberShipping !== null && $memberShipping !== '') ? (string) $memberShipping : '0', 'Shipping rate in INR for active 5-year members');
        }
        SiteSetting::set('free_first_bottle_enabled', $request->boolean('free_first_bottle_enabled') ? '1' : '0');
        SiteSetting::set('guest_checkout_enabled', $request->boolean('guest_checkout_enabled') ? '1' : '0', 'Enable guest checkout for non-logged-in customers');
        SiteSetting::set('support_phone', $validated['support_phone']);
        SiteSetting::set('support_email', $validated['support_email']);
        SiteSetting::set('ghat_location_default', $validated['ghat_location_default']);

        if ($request->boolean('meta_settings_present')) {
            SiteSetting::set('meta_pixel_enabled', $request->boolean('meta_pixel_enabled') ? '1' : '0', 'Enable Meta Pixel & Conversions API tracking');
            SiteSetting::set('meta_pixel_id', trim((string) ($validated['meta_pixel_id'] ?? '')), 'Meta Pixel ID');
            SiteSetting::set('meta_capi_enabled', $request->boolean('meta_capi_enabled') ? '1' : '0', 'Enable server-to-server Meta Conversions API');
            SiteSetting::set('meta_test_event_code', trim((string) ($validated['meta_test_event_code'] ?? '')), 'Meta Events Manager Test Event Code');
            SiteSetting::set('meta_graph_api_version', trim((string) ($validated['meta_graph_api_version'] ?? 'v22.0')) ?: 'v22.0', 'Meta Graph API version');
            SiteSetting::set('meta_capi_pageview_enabled', $request->boolean('meta_capi_pageview_enabled') ? '1' : '0', 'Also send PageView server-to-server');
            SiteSetting::set('meta_exclude_admins', $request->boolean('meta_exclude_admins') ? '1' : '0', 'Exclude logged-in admin users from Meta tracking');
            SiteSetting::set('meta_cod_purchase_trigger', $validated['meta_cod_purchase_trigger'] ?? 'on_order_placed', 'When to trigger Purchase for COD orders');
            SiteSetting::set('meta_recurring_event_mode', $validated['meta_recurring_event_mode'] ?? 'purchase', 'How recurring subscription charges are reported to Meta');
            SiteSetting::set('meta_consent_banner_enabled', $request->boolean('meta_consent_banner_enabled') ? '1' : '0', 'Show cookie consent banner before granting Meta Pixel consent');
            SiteSetting::set('meta_debug_logging', $request->boolean('meta_debug_logging') ? '1' : '0', 'Log Meta CAPI successes to meta-pixel.log');

            if ($request->boolean('clear_meta_capi_access_token')) {
                SiteSetting::set('meta_capi_access_token_encrypted', '', 'Encrypted Meta CAPI Access Token');
            } elseif (! empty(trim((string) ($validated['meta_capi_access_token'] ?? '')))) {
                SiteSetting::set(
                    'meta_capi_access_token_encrypted',
                    Crypt::encryptString(trim((string) $validated['meta_capi_access_token'])),
                    'Encrypted Meta CAPI Access Token'
                );
            }

            $this->metaConfig->forgetCache();
        }

        if ($request->boolean('google_settings_present')) {
            SiteSetting::set('google_tracking_enabled', $request->boolean('google_tracking_enabled') ? '1' : '0', 'Enable Google Analytics & Google Ads tracking');
            SiteSetting::set('google_tag_id', strtoupper(trim((string) ($validated['google_tag_id'] ?? ''))), 'Primary Google Tag / GTM Container ID');
            SiteSetting::set('google_ga4_measurement_id', strtoupper(trim((string) ($validated['google_ga4_measurement_id'] ?? ''))), 'Optional GA4 Measurement ID');
            SiteSetting::set('google_ads_conversion_id', strtoupper(trim((string) ($validated['google_ads_conversion_id'] ?? ''))), 'Optional Google Ads Conversion ID');
            SiteSetting::set('google_ads_purchase_label', trim((string) ($validated['google_ads_purchase_label'] ?? '')), 'Google Ads Purchase conversion label');
            SiteSetting::set('google_ads_begin_checkout_label', trim((string) ($validated['google_ads_begin_checkout_label'] ?? '')), 'Google Ads Begin Checkout conversion label');
            SiteSetting::set('google_ads_add_to_cart_label', trim((string) ($validated['google_ads_add_to_cart_label'] ?? '')), 'Google Ads Add to Cart conversion label');
            SiteSetting::set('google_ads_lead_label', trim((string) ($validated['google_ads_lead_label'] ?? '')), 'Google Ads Lead conversion label');
            SiteSetting::set('google_ads_signup_label', trim((string) ($validated['google_ads_signup_label'] ?? '')), 'Google Ads Sign Up conversion label');
            SiteSetting::set('google_ads_subscribe_label', trim((string) ($validated['google_ads_subscribe_label'] ?? '')), 'Google Ads Subscribe conversion label');
            SiteSetting::set('google_ads_contact_label', trim((string) ($validated['google_ads_contact_label'] ?? '')), 'Google Ads Contact conversion label');
            SiteSetting::set('google_enhanced_conversions_enabled', $request->boolean('google_enhanced_conversions_enabled') ? '1' : '0', 'Enable Google Ads Enhanced Conversions hashed user_data');
            SiteSetting::set('google_exclude_admins', $request->boolean('google_exclude_admins') ? '1' : '0', 'Exclude logged-in admins from Google tracking');
            SiteSetting::set('google_cod_purchase_trigger', $validated['google_cod_purchase_trigger'] ?? 'on_order_placed', 'When to trigger Google Purchase for COD orders');
            SiteSetting::set('google_consent_banner_enabled', $request->boolean('google_consent_banner_enabled') ? '1' : '0', 'Enable Google Consent Mode v2 cookie banner');
            SiteSetting::set('google_tracking_debug_logging', $request->boolean('google_tracking_debug_logging') ? '1' : '0', 'Log Google Measurement Protocol events to google-tracking.log');

            if ($request->boolean('clear_google_ga4_api_secret')) {
                SiteSetting::set('google_ga4_api_secret_encrypted', '', 'Encrypted GA4 Measurement Protocol API Secret');
            } elseif (! empty(trim((string) ($validated['google_ga4_api_secret'] ?? '')))) {
                SiteSetting::set(
                    'google_ga4_api_secret_encrypted',
                    Crypt::encryptString(trim((string) $validated['google_ga4_api_secret'])),
                    'Encrypted GA4 Measurement Protocol API Secret'
                );
            }

            $this->googleConfig->forgetCache();
        }

        return back()->with('success', 'Dynamic pricing rules and platform settings updated successfully.');
    }

    /**
     * Send a diagnostic CAPI ping from the settings page.
     */
    public function testMetaCapi(Request $request, MetaEventDispatcher $dispatcher): RedirectResponse
    {
        $result = $dispatcher->sendDiagnosticTestEvent(null, $request);

        if ($result['success']) {
            return back()->with(
                'success',
                "Meta CAPI diagnostic test succeeded! Event ID: {$result['event_id']} · HTTP {$result['http_status']} · FB Trace: ".($result['fbtrace_id'] ?? 'N/A')
            );
        }

        return back()->with('error', $result['message']);
    }

    /**
     * Validate GA4 Measurement Protocol connectivity from the settings page.
     */
    public function testGoogleMeasurement(Request $request, GoogleEventDispatcher $dispatcher): RedirectResponse
    {
        $result = $dispatcher->sendDiagnosticMeasurementTest($request);

        if ($result['success']) {
            return back()->with('success', $result['message']);
        }

        return back()->with('error', $result['message']);
    }
}
