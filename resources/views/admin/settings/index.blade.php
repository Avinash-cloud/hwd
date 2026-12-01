<x-admin-layout title="Platform Settings">
    <x-slot name="header">Settings</x-slot>

    <div class="max-w-3xl bg-white border border-slate-200 rounded-xl p-6 sm:p-8">
        <div class="mb-6 pb-5 border-b border-slate-100">
            <h1 class="text-lg font-semibold text-slate-900">Platform & Pricing Settings</h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage devotee membership contribution terms, default shipping charges, and automated benefit rules.</p>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 border border-red-200 p-3.5 text-xs text-red-800 space-y-1">
                <div class="font-semibold">Please correct the following errors:</div>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6 text-xs text-slate-700">
            @csrf

            <!-- Membership & Delivery Pricing Section -->
            <div class="space-y-4">
                <h2 class="text-sm font-semibold text-slate-900">Membership & Shipping Rules</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">One-Time Membership Fee (INR) *</label>
                        <input type="number"
                               step="0.01"
                               name="membership_fee"
                               value="{{ old('membership_fee', $settings['membership_fee']) }}"
                               required
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Default: ₹500.00 for 5 years</span>
                    </div>

                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Membership Validity Duration (Years) *</label>
                        <input type="number"
                               name="membership_validity_years"
                               value="{{ old('membership_validity_years', $settings['membership_validity_years']) }}"
                               required
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Standard tenure: 5 Years</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Standard Shipping Rate per Order (INR) *</label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               name="shipping_charge"
                               value="{{ old('shipping_charge', $settings['shipping_charge']) }}"
                               required
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Default fee for non-members / guest orders (Default: ₹149.00)</span>
                    </div>

                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Member Shipping Rate per Order (INR)</label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               name="member_shipping_charge"
                               value="{{ old('member_shipping_charge', $settings['member_shipping_charge'] ?? '0') }}"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Special rate for active 5-Year Members (Set ₹0.00 for Free Member Delivery)</span>
                    </div>
                </div>

                <input type="hidden" name="free_first_bottle_enabled" value="0">
                <div class="p-3 bg-amber-50/50 border border-amber-200/70 rounded-lg text-xs space-y-1">
                    <span class="text-amber-900 block font-semibold text-xs">Monthly Recurring Auto-Debit &amp; Auto-Renewal Policy</span>
                    <span class="text-[11px] text-slate-600 block leading-relaxed">
                        Every month, the member auto-debit mandate debits: <strong>Active Product Price</strong> (from Membership Catalog) + <strong>Delivery Charge</strong>. Upon tenure completion, active mandates automatically renew the membership with no extra commitment fee.
                    </span>
                </div>
            </div>

            <!-- Guest Checkout & Customer Onboarding Section -->
            <div class="pt-5 border-t border-slate-100 space-y-4">
                <h2 class="text-sm font-semibold text-slate-900">Guest Checkout & Customer Access</h2>

                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl">
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox"
                               name="guest_checkout_enabled"
                               value="1"
                               {{ $settings['guest_checkout_enabled'] === '1' ? 'checked' : '' }}
                               class="mt-1 rounded text-amber-600 focus:ring-amber-600 border-slate-300">
                        <div>
                            <span class="text-slate-900 block font-semibold text-xs">Allow Guest Checkout for Non-Logged-In Devotees</span>
                            <span class="text-[11px] text-slate-500 block mt-0.5">
                                When enabled, customers can add sacred items to cart and checkout directly without logging in or holding a 5-Year Membership. They can optionally create an account during checkout or from their order confirmation page.
                            </span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Devotee Support & Provenance Metadata Section -->
            <div class="pt-5 border-t border-slate-100 space-y-4">
                <h2 class="text-sm font-semibold text-slate-900">Devotee Support & Provenance Defaults</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Devotee Care Phone Number *</label>
                        <input type="text"
                               name="support_phone"
                               value="{{ old('support_phone', $settings['support_phone']) }}"
                               required
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Official Contact Email *</label>
                        <input type="email"
                               name="support_email"
                               value="{{ old('support_email', $settings['support_email']) }}"
                               required
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                    </div>
                </div>

                <div>
                    <label class="block font-medium text-slate-700 mb-1">Default Holy Sourcing Ghat *</label>
                    <input type="text"
                           name="ghat_location_default"
                           value="{{ old('ghat_location_default', $settings['ghat_location_default']) }}"
                           required
                           class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                </div>
            </div>

            <!-- Meta Pixel & Conversions API Section -->
            <div class="space-y-4 pt-4 border-t border-slate-100">
                <input type="hidden" name="meta_settings_present" value="1" />

                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Meta Pixel &amp; Conversions API (Ads Tracking)</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Configure dual browser Pixel + server-to-server CAPI attribution with shared event deduplication.</p>
                    </div>
                    <a href="{{ route('admin.meta-tracking.index') }}" class="text-[11px] font-medium text-amber-700 hover:text-amber-800">
                        View CAPI Delivery Monitor &rarr;
                    </a>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex items-start gap-3 p-3.5 bg-slate-50 border border-slate-200 rounded-lg">
                        <input type="checkbox"
                               name="meta_pixel_enabled"
                               id="meta_pixel_enabled"
                               value="1"
                               {{ old('meta_pixel_enabled', $settings['meta_pixel_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <label for="meta_pixel_enabled" class="cursor-pointer">
                            <span class="font-semibold text-slate-800 block">Enable Meta Pixel Tracking</span>
                            <span class="text-[11px] text-slate-500">Activates browser Pixel and attribution capture across the storefront.</span>
                        </label>
                    </div>

                    <div class="flex items-start gap-3 p-3.5 bg-slate-50 border border-slate-200 rounded-lg">
                        <input type="checkbox"
                               name="meta_capi_enabled"
                               id="meta_capi_enabled"
                               value="1"
                               {{ old('meta_capi_enabled', $settings['meta_capi_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <label for="meta_capi_enabled" class="cursor-pointer">
                            <span class="font-semibold text-slate-800 block">Enable Server-to-Server CAPI</span>
                            <span class="text-[11px] text-slate-500">Queues Conversions API events to Meta Graph API for lossless attribution.</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="meta_pixel_id" class="block font-medium text-slate-700 mb-1">Meta Pixel ID</label>
                        <input type="text"
                               id="meta_pixel_id"
                               name="meta_pixel_id"
                               value="{{ old('meta_pixel_id', $settings['meta_pixel_id']) }}"
                               placeholder="e.g. 123456789012345"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Digits only. Leave blank to fall back to META_PIXEL_ID in .env.</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <label for="meta_capi_access_token" class="block font-medium text-slate-700">Meta CAPI Access Token</label>
                            @if($settings['meta_has_db_token'])
                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold border border-emerald-200">Encrypted in DB</span>
                            @elseif($settings['meta_has_token'])
                                <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold border border-blue-200">Configured via .env</span>
                            @else
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-medium">Not set</span>
                            @endif
                        </div>
                        <input type="password"
                               id="meta_capi_access_token"
                               name="meta_capi_access_token"
                               autocomplete="new-password"
                               placeholder="{{ $settings['meta_has_token'] ? '•••••••••••••••••••• (leave blank to keep existing)' : 'Paste Meta System User Access Token' }}"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        @if($settings['meta_has_db_token'])
                            <label class="inline-flex items-center gap-1.5 mt-1.5 text-[11px] text-rose-700 cursor-pointer">
                                <input type="checkbox" name="clear_meta_capi_access_token" value="1" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500" />
                                <span>Clear stored DB access token (reverts to .env if set)</span>
                            </label>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="meta_test_event_code" class="block font-medium text-slate-700 mb-1">Events Manager Test Event Code</label>
                        <input type="text"
                               id="meta_test_event_code"
                               name="meta_test_event_code"
                               value="{{ old('meta_test_event_code', $settings['meta_test_event_code']) }}"
                               placeholder="e.g. TEST12345 (clear for production)"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                    </div>

                    <div>
                        <label for="meta_graph_api_version" class="block font-medium text-slate-700 mb-1">Graph API Version</label>
                        <input type="text"
                               id="meta_graph_api_version"
                               name="meta_graph_api_version"
                               value="{{ old('meta_graph_api_version', $settings['meta_graph_api_version']) }}"
                               placeholder="v22.0"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="meta_cod_purchase_trigger" class="block font-medium text-slate-700 mb-1">COD Purchase Trigger Timing</label>
                        <select id="meta_cod_purchase_trigger"
                                name="meta_cod_purchase_trigger"
                                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                            <option value="on_order_placed" {{ old('meta_cod_purchase_trigger', $settings['meta_cod_purchase_trigger']) === 'on_order_placed' ? 'selected' : '' }}>When Order Is Placed (Default)</option>
                            <option value="on_delivered" {{ old('meta_cod_purchase_trigger', $settings['meta_cod_purchase_trigger']) === 'on_delivered' ? 'selected' : '' }}>Only When COD Order Is Delivered</option>
                        </select>
                    </div>

                    <div>
                        <label for="meta_recurring_event_mode" class="block font-medium text-slate-700 mb-1">Recurring Subscription Renewal Event</label>
                        <select id="meta_recurring_event_mode"
                                name="meta_recurring_event_mode"
                                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                            <option value="purchase" {{ old('meta_recurring_event_mode', $settings['meta_recurring_event_mode']) === 'purchase' ? 'selected' : '' }}>Standard Purchase Event (Default)</option>
                            <option value="custom" {{ old('meta_recurring_event_mode', $settings['meta_recurring_event_mode']) === 'custom' ? 'selected' : '' }}>Custom SubscriptionRenewal Event</option>
                            <option value="disabled" {{ old('meta_recurring_event_mode', $settings['meta_recurring_event_mode']) === 'disabled' ? 'selected' : '' }}>Disabled (Do Not Track Renewals)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="meta_exclude_admins"
                               value="1"
                               {{ old('meta_exclude_admins', $settings['meta_exclude_admins']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Exclude Logged-in Admins</span>
                            <span class="text-[11px] text-slate-500">Prevents internal admin QA from polluting ad attribution.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="meta_capi_pageview_enabled"
                               value="1"
                               {{ old('meta_capi_pageview_enabled', $settings['meta_capi_pageview_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Mirror PageView via CAPI</span>
                            <span class="text-[11px] text-slate-500">Higher queue volume; usually keep off unless needed.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="meta_consent_banner_enabled"
                               value="1"
                               {{ old('meta_consent_banner_enabled', $settings['meta_consent_banner_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Enable Cookie Consent Banner</span>
                            <span class="text-[11px] text-slate-500">Holds browser Pixel consent until visitor accepts cookies.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="meta_debug_logging"
                               value="1"
                               {{ old('meta_debug_logging', $settings['meta_debug_logging']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Verbose CAPI Debug Logging</span>
                            <span class="text-[11px] text-slate-500">Logs successful dispatches to <code class="font-mono">meta-pixel.log</code>.</span>
                        </span>
                    </label>
                </div>

                <div class="p-3 bg-amber-50/70 border border-amber-200 rounded-lg flex flex-wrap items-center justify-between gap-2">
                    <div class="text-[11px] text-amber-900">
                        <span class="font-semibold">Meta Commerce Catalog Feed URL:</span>
                        <code class="font-mono bg-white px-1.5 py-0.5 rounded border border-amber-200 ml-1">{{ route('feeds.meta-catalog') }}</code>
                    </div>
                    <a href="{{ route('feeds.meta-catalog') }}" target="_blank" class="text-[11px] font-semibold text-amber-800 hover:text-amber-900 underline">
                        Open XML Feed &nearr;
                    </a>
                </div>
            </div>

            <!-- Google Analytics 4 & Google Ads (GTM / gtag) Section -->
            <div id="google-tracking-settings" class="space-y-4 pt-4 border-t border-slate-100">
                <input type="hidden" name="google_settings_present" value="1" />

                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Google Analytics 4 &amp; Google Ads (GTM / gtag)</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Configure Google Tag Manager (<code class="font-mono">GTM-</code>), GA4 Measurement (<code class="font-mono">G-</code>), and Google Ads (<code class="font-mono">AW-</code>) ecommerce &amp; lead conversion events.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex items-start gap-3 p-3.5 bg-slate-50 border border-slate-200 rounded-lg">
                        <input type="checkbox"
                               name="google_tracking_enabled"
                               id="google_tracking_enabled"
                               value="1"
                               {{ old('google_tracking_enabled', $settings['google_tracking_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <label for="google_tracking_enabled" class="cursor-pointer">
                            <span class="font-semibold text-slate-800 block">Enable Google Analytics &amp; Ads Tracking</span>
                            <span class="text-[11px] text-slate-500">Injects GTM / Google Tag script and pushes GA4 &amp; Ads events to <code class="font-mono">dataLayer</code>.</span>
                        </label>
                    </div>

                    <div class="flex items-start gap-3 p-3.5 bg-slate-50 border border-slate-200 rounded-lg">
                        <input type="checkbox"
                               name="google_enhanced_conversions_enabled"
                               id="google_enhanced_conversions_enabled"
                               value="1"
                               {{ old('google_enhanced_conversions_enabled', $settings['google_enhanced_conversions_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <label for="google_enhanced_conversions_enabled" class="cursor-pointer">
                            <span class="font-semibold text-slate-800 block">Enable Google Ads Enhanced Conversions</span>
                            <span class="text-[11px] text-slate-500">Includes SHA-256 hashed email, phone, and address in <code class="font-mono">user_data</code>.</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="google_tag_id" class="block font-medium text-slate-700 mb-1">Primary Google Tag / GTM ID</label>
                        <input type="text"
                               id="google_tag_id"
                               name="google_tag_id"
                               value="{{ old('google_tag_id', $settings['google_tag_id']) }}"
                               placeholder="e.g. GTM-MV7NX352"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono uppercase focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Supports <code class="font-mono">GTM-...</code>, <code class="font-mono">G-...</code>, or <code class="font-mono">AW-...</code>.</span>
                    </div>

                    <div>
                        <label for="google_ga4_measurement_id" class="block font-medium text-slate-700 mb-1">GA4 Measurement ID (Optional)</label>
                        <input type="text"
                               id="google_ga4_measurement_id"
                               name="google_ga4_measurement_id"
                               value="{{ old('google_ga4_measurement_id', $settings['google_ga4_measurement_id']) }}"
                               placeholder="e.g. G-XXXXXXXXXX"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono uppercase focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Needed only for direct <code class="font-mono">gtag</code> GA4 or server Measurement Protocol.</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="google_ads_conversion_id" class="block font-medium text-slate-700 mb-1">Google Ads Conversion ID (Optional)</label>
                        <input type="text"
                               id="google_ads_conversion_id"
                               name="google_ads_conversion_id"
                               value="{{ old('google_ads_conversion_id', $settings['google_ads_conversion_id']) }}"
                               placeholder="e.g. AW-123456789"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono uppercase focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        <span class="text-[11px] text-slate-500 mt-1 block">Leave blank if Google Ads tags are managed inside GTM.</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <label for="google_ga4_api_secret" class="block font-medium text-slate-700">GA4 Measurement Protocol API Secret</label>
                            @if($settings['google_has_db_api_secret'])
                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold border border-emerald-200">Encrypted in DB</span>
                            @elseif($settings['google_has_api_secret'])
                                <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold border border-blue-200">Configured via .env</span>
                            @else
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-medium">Optional</span>
                            @endif
                        </div>
                        <input type="password"
                               id="google_ga4_api_secret"
                               name="google_ga4_api_secret"
                               autocomplete="new-password"
                               placeholder="{{ $settings['google_has_api_secret'] ? '•••••••••••••••••••• (leave blank to keep existing)' : 'Optional GA4 MP secret for server-only renewals/COD' }}"
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:border-amber-600 focus:ring-1 focus:ring-amber-600" />
                        @if($settings['google_has_db_api_secret'])
                            <label class="inline-flex items-center gap-1.5 mt-1.5 text-[11px] text-rose-700 cursor-pointer">
                                <input type="checkbox" name="clear_google_ga4_api_secret" value="1" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500" />
                                <span>Clear stored DB API secret</span>
                            </label>
                        @endif
                    </div>
                </div>

                <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-lg space-y-3">
                    <div>
                        <span class="font-semibold text-slate-800 block">Direct Google Ads Conversion Labels (Optional)</span>
                        <span class="text-[11px] text-slate-500">Only needed if you want direct <code class="font-mono">gtag('event', 'conversion')</code> calls in addition to GTM <code class="font-mono">dataLayer</code> events.</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="google_ads_purchase_label" class="block font-medium text-slate-700 mb-1">Purchase Label</label>
                            <input type="text" id="google_ads_purchase_label" name="google_ads_purchase_label" value="{{ old('google_ads_purchase_label', $settings['google_ads_purchase_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                        <div>
                            <label for="google_ads_begin_checkout_label" class="block font-medium text-slate-700 mb-1">Begin Checkout Label</label>
                            <input type="text" id="google_ads_begin_checkout_label" name="google_ads_begin_checkout_label" value="{{ old('google_ads_begin_checkout_label', $settings['google_ads_begin_checkout_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                        <div>
                            <label for="google_ads_add_to_cart_label" class="block font-medium text-slate-700 mb-1">Add to Cart Label</label>
                            <input type="text" id="google_ads_add_to_cart_label" name="google_ads_add_to_cart_label" value="{{ old('google_ads_add_to_cart_label', $settings['google_ads_add_to_cart_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                        <div>
                            <label for="google_ads_lead_label" class="block font-medium text-slate-700 mb-1">Generate Lead Label</label>
                            <input type="text" id="google_ads_lead_label" name="google_ads_lead_label" value="{{ old('google_ads_lead_label', $settings['google_ads_lead_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                        <div>
                            <label for="google_ads_signup_label" class="block font-medium text-slate-700 mb-1">Sign Up Label</label>
                            <input type="text" id="google_ads_signup_label" name="google_ads_signup_label" value="{{ old('google_ads_signup_label', $settings['google_ads_signup_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                        <div>
                            <label for="google_ads_subscribe_label" class="block font-medium text-slate-700 mb-1">Subscribe Label</label>
                            <input type="text" id="google_ads_subscribe_label" name="google_ads_subscribe_label" value="{{ old('google_ads_subscribe_label', $settings['google_ads_subscribe_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                        <div>
                            <label for="google_ads_contact_label" class="block font-medium text-slate-700 mb-1">Contact / WhatsApp / Call</label>
                            <input type="text" id="google_ads_contact_label" name="google_ads_contact_label" value="{{ old('google_ads_contact_label', $settings['google_ads_contact_label']) }}" placeholder="AbCdEfGhIjKl..." class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 font-mono" />
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="google_cod_purchase_trigger" class="block font-medium text-slate-700 mb-1">Google COD Purchase Trigger Timing</label>
                        <select id="google_cod_purchase_trigger"
                                name="google_cod_purchase_trigger"
                                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                            <option value="on_order_placed" {{ old('google_cod_purchase_trigger', $settings['google_cod_purchase_trigger']) === 'on_order_placed' ? 'selected' : '' }}>When Order Is Placed (Default)</option>
                            <option value="on_delivered" {{ old('google_cod_purchase_trigger', $settings['google_cod_purchase_trigger']) === 'on_delivered' ? 'selected' : '' }}>Only When COD Order Is Delivered (via GA4 MP)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="google_exclude_admins"
                               value="1"
                               {{ old('google_exclude_admins', $settings['google_exclude_admins']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Exclude Logged-in Admins</span>
                            <span class="text-[11px] text-slate-500">Prevents internal QA from skewing GA4 &amp; Ads metrics.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="google_consent_banner_enabled"
                               value="1"
                               {{ old('google_consent_banner_enabled', $settings['google_consent_banner_enabled']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Consent Mode v2 Banner</span>
                            <span class="text-[11px] text-slate-500">Defaults <code class="font-mono">ad_storage</code>/<code class="font-mono">analytics_storage</code> to denied until accepted.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-lg cursor-pointer">
                        <input type="checkbox"
                               name="google_tracking_debug_logging"
                               value="1"
                               {{ old('google_tracking_debug_logging', $settings['google_tracking_debug_logging']) === '1' ? 'checked' : '' }}
                               class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500" />
                        <span>
                            <span class="font-medium text-slate-800 block">Verbose MP Logging</span>
                            <span class="text-[11px] text-slate-500">Logs server MP events to <code class="font-mono">google-tracking.log</code>.</span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="pt-5 border-t border-slate-100 flex justify-end">
                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg text-xs shadow-xs transition">
                    Save Settings
                </button>
            </div>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="text-slate-600">
                <span class="font-semibold text-slate-800">Test Server-to-Server CAPI Connection:</span>
                <span class="block text-[11px] text-slate-500">Sends a diagnostic <code class="font-mono">PageView</code> ping to Meta Graph API using your active Pixel ID and Token (and Test Event Code if set).</span>
            </div>
            <form method="POST" action="{{ route('admin.settings.metaTest') }}">
                @csrf
                <button type="submit" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg text-xs transition cursor-pointer">
                    Send CAPI Test Event
                </button>
            </form>
        </div>

        <div class="mt-4 pt-5 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="text-slate-600">
                <span class="font-semibold text-slate-800">Test GA4 Measurement Protocol (Optional):</span>
                <span class="block text-[11px] text-slate-500">Validates server-side GA4 MP connectivity against Google's <code class="font-mono">/debug/mp/collect</code> endpoint when GA4 Measurement ID and API Secret are configured.</span>
            </div>
            <form method="POST" action="{{ route('admin.settings.googleTest') }}">
                @csrf
                <button type="submit" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white font-medium rounded-lg text-xs transition cursor-pointer">
                    Validate GA4 MP Connection
                </button>
            </form>
        </div>
    </div>
</x-admin-layout>
