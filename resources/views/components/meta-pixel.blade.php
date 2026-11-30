@if ($enabled && $pixelId)
    @php
        $pixelConfig = [
            'enabled' => true,
            'pixelId' => $pixelId,
            'consentRequired' => $consentRequired,
            'consentGranted' => $consentGranted,
            'trackEndpoint' => route('meta.track'),
        ];
    @endphp
    <script>
        window.__META_PIXEL_CONFIG__ = @json($pixelConfig);
        window.__META_INITIAL_EVENTS__ = @json($events);

        !function(f,b,e,v,n,t,s)
        {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
        n.callMethod.apply(n,arguments):n.queue.push(arguments)};
        if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
        n.queue=[];t=b.createElement(e);t.async=!0;
        t.src=v;s=b.getElementsByTagName(e)[0];
        s.parentNode.insertBefore(t,s)}(window, document,'script',
        'https://connect.facebook.net/en_US/fbevents.js');

        @if ($consentRequired && ! $consentGranted)
            fbq('consent', 'revoke');
        @elseif ($consentRequired && $consentGranted)
            fbq('consent', 'grant');
        @endif

        @if (! empty($advancedMatching))
            fbq('init', @json($pixelId), @json($advancedMatching));
        @else
            fbq('init', @json($pixelId));
        @endif

        (function () {
            var events = window.__META_INITIAL_EVENTS__ || [];
            for (var i = 0; i < events.length; i++) {
                var evt = events[i];
                var method = evt.is_custom ? 'trackCustom' : 'track';
                var payload = (evt.custom_data && !Array.isArray(evt.custom_data)) ? evt.custom_data : {};
                fbq(method, evt.event_name, payload, { eventID: evt.event_id });
            }
        })();
    </script>
    @if (! $consentRequired || $consentGranted)
        <noscript>
            <img height="1" width="1" style="display:none" alt=""
                 src="https://www.facebook.com/tr?id={{ urlencode($pixelId) }}&ev=PageView&noscript=1" />
        </noscript>
    @endif
@endif
