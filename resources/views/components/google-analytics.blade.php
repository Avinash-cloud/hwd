@if ($enabled && $tagId && $scriptUrl)
    @php
        $googleConfig = [
            'enabled' => true,
            'tagId' => $tagId,
            'isGtm' => $isGtm,
            'ga4Id' => $ga4Id,
            'adsId' => $adsId,
            'adsLabels' => (object) $adsLabels,
            'enhancedConversions' => $enhancedConversions,
            'consentRequired' => $consentRequired,
            'consentGranted' => $consentGranted,
        ];
    @endphp
    <script>
        window.__GOOGLE_TRACKING_CONFIG__ = @json($googleConfig);
        window.__GOOGLE_INITIAL_EVENTS__ = @json($events);
        window.__GOOGLE_TRACKED_EVENT_IDS__ = window.__GOOGLE_TRACKED_EVENT_IDS__ || {};
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}

        @if ($consentRequired && ! $consentGranted)
            gtag('consent', 'default', {
                ad_storage: 'denied',
                ad_user_data: 'denied',
                ad_personalization: 'denied',
                analytics_storage: 'denied'
            });
        @elseif ($consentRequired && $consentGranted)
            gtag('consent', 'default', {
                ad_storage: 'granted',
                ad_user_data: 'granted',
                ad_personalization: 'granted',
                analytics_storage: 'granted'
            });
        @endif

        @if ($isGtm)
            window.dataLayer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
        @endif
    </script>
    <script async src="{{ $scriptUrl }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());

        @if ($ga4Id && $ga4Id !== $tagId)
            gtag('config', @json($ga4Id));
        @elseif (! $isGtm && str_starts_with(strtoupper($tagId), 'G-'))
            gtag('config', @json($tagId));
        @endif

        @if ($adsId)
            gtag('config', @json($adsId), @json($enhancedConversions ? ['allow_enhanced_conversions' => true] : (object) []));
        @endif

        @if ($enhancedConversions && ! empty($initialUserData))
            gtag('set', 'user_data', @json($initialUserData));
            window.dataLayer.push({ user_data: @json($initialUserData) });
        @endif

        (function () {
            var cfg = window.__GOOGLE_TRACKING_CONFIG__ || {};
            var events = window.__GOOGLE_INITIAL_EVENTS__ || [];
            var ecommerceKeys = ['currency', 'value', 'transaction_id', 'tax', 'shipping', 'coupon', 'payment_type', 'item_list_id', 'item_list_name', 'items'];

            for (var i = 0; i < events.length; i++) {
                var evt = events[i];
                if (!evt || !evt.event_name) continue;
                var eid = evt.event_id || ('ga_init_' + i);
                if (window.__GOOGLE_TRACKED_EVENT_IDS__[eid]) continue;
                window.__GOOGLE_TRACKED_EVENT_IDS__[eid] = true;

                var params = (evt.params && !Array.isArray(evt.params)) ? evt.params : {};
                var userData = (evt.user_data && !Array.isArray(evt.user_data) && Object.keys(evt.user_data).length > 0) ? evt.user_data : null;

                if (cfg.enhancedConversions && userData) {
                    gtag('set', 'user_data', userData);
                }

                var hasEcommerce = Boolean(params.items || params.transaction_id || params.item_list_id);
                var dataLayerEntry = { event: evt.event_name, event_id: eid };

                if (userData) {
                    dataLayerEntry.user_data = userData;
                }

                if (hasEcommerce) {
                    window.dataLayer.push({ ecommerce: null });
                    var ecom = {};
                    for (var key in params) {
                        if (!Object.prototype.hasOwnProperty.call(params, key)) continue;
                        if (ecommerceKeys.indexOf(key) !== -1) {
                            ecom[key] = params[key];
                        } else {
                            dataLayerEntry[key] = params[key];
                        }
                    }
                    dataLayerEntry.ecommerce = ecom;
                } else {
                    for (var k in params) {
                        if (Object.prototype.hasOwnProperty.call(params, k)) {
                            dataLayerEntry[k] = params[k];
                        }
                    }
                }

                window.dataLayer.push(dataLayerEntry);

                if (cfg.ga4Id) {
                    gtag('event', evt.event_name, params);
                }

                if (cfg.adsId && evt.ads_key && cfg.adsLabels && cfg.adsLabels[evt.ads_key]) {
                    var convPayload = {
                        send_to: cfg.adsId + '/' + cfg.adsLabels[evt.ads_key]
                    };
                    if (typeof params.value !== 'undefined') convPayload.value = params.value;
                    if (params.currency) convPayload.currency = params.currency;
                    if (params.transaction_id) convPayload.transaction_id = params.transaction_id;
                    gtag('event', 'conversion', convPayload);
                }
            }
        })();
    </script>
@endif
