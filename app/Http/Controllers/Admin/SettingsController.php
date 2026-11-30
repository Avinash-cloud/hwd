<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        protected MetaConfigService $metaConfig
    ) {}

    public function index(): View
    {
        $meta = $this->metaConfig->getSettings();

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
}
