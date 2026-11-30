const ALLOWED_BEACON_EVENTS = ['Search', 'ViewContent', 'Contact', 'CustomizeProduct', 'ViewCart'];

function getConfig() {
    return window.__META_PIXEL_CONFIG__ || { enabled: false };
}

function setConsentCookie(value) {
    const maxAge = 60 * 60 * 24 * 180;
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `hb_cookie_consent=${encodeURIComponent(value)}; path=/; max-age=${maxAge}; SameSite=Lax${secure}`;
}

export const HaridwarMeta = {
    isEnabled() {
        return Boolean(getConfig().enabled);
    },

    generateEventId(prefix = 'hb') {
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            return `${prefix}_${crypto.randomUUID()}`;
        }

        return `${prefix}_${Date.now()}_${Math.random().toString(36).slice(2, 12)}`;
    },

    /**
     * Fire a browser Meta Pixel event (used alongside server-dispatched CAPI events with matching eventId).
     */
    track(eventName, customData = {}, eventId = null, isCustom = false) {
        if (!this.isEnabled() || typeof window.fbq !== 'function') {
            return null;
        }

        const resolvedId = eventId || this.generateEventId('evt');
        const method = isCustom ? 'trackCustom' : 'track';
        const payload = (customData && typeof customData === 'object' && !Array.isArray(customData)) ? customData : {};

        try {
            window.fbq(method, eventName, payload, { eventID: resolvedId });
        } catch (err) {
            if (window.console && console.debug) {
                console.debug('Meta Pixel track failed:', err);
            }
        }

        return resolvedId;
    },

    /**
     * Dispatch a server-side CAPI beacon for allowlisted client interactions (using matching eventId).
     */
    sendBeacon(eventName, customData = {}, eventId = null) {
        const cfg = getConfig();
        if (!cfg.enabled || !cfg.trackEndpoint || !ALLOWED_BEACON_EVENTS.includes(eventName)) {
            return;
        }

        const resolvedId = eventId || this.generateEventId('bcn');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const body = JSON.stringify({
            event_name: eventName,
            event_id: resolvedId,
            event_source_url: window.location.href,
            custom_data: customData || {},
        });

        try {
            fetch(cfg.trackEndpoint, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
            }).catch(() => {});
        } catch {
            // Silently ignore network errors on non-blocking analytics beacons
        }
    },

    /**
     * Fire both browser Pixel and CAPI beacon with a shared eventId.
     */
    trackDual(eventName, customData = {}, prefix = 'evt') {
        const eventId = this.generateEventId(prefix);
        this.track(eventName, customData, eventId, false);
        this.sendBeacon(eventName, customData, eventId);

        return eventId;
    },

    /**
     * Fire a server-returned meta_event payload (from JSON responses like /cart/add or /razorpay-order).
     */
    trackServerPrepared(metaEvent) {
        if (!metaEvent || !metaEvent.event_name) {
            return null;
        }

        return this.track(
            metaEvent.event_name,
            metaEvent.custom_data || {},
            metaEvent.event_id || null,
            Boolean(metaEvent.is_custom)
        );
    },

    grantConsent() {
        setConsentCookie('accepted');
        if (typeof window.fbq === 'function') {
            window.fbq('consent', 'grant');
        }
        const cfg = getConfig();
        if (cfg) {
            cfg.consentGranted = true;
        }
    },

    revokeConsent() {
        setConsentCookie('declined');
        if (typeof window.fbq === 'function') {
            window.fbq('consent', 'revoke');
        }
        const cfg = getConfig();
        if (cfg) {
            cfg.consentGranted = false;
        }
    },
};

window.HaridwarMeta = HaridwarMeta;

// Delegated tracking for WhatsApp / Phone contact links and Cart drawer clicks
document.addEventListener('click', (event) => {
    const anchor = event.target.closest('a[href]');
    if (anchor) {
        const href = anchor.getAttribute('href') || '';
        if (href.includes('wa.me/') || href.includes('api.whatsapp.com')) {
            HaridwarMeta.trackDual('Contact', {
                content_name: anchor.textContent?.trim().slice(0, 100) || 'WhatsApp CTA',
                content_category: 'WhatsApp',
                method: 'whatsapp',
                target: window.location.pathname,
            }, 'wa');
        } else if (href.startsWith('tel:')) {
            HaridwarMeta.trackDual('Contact', {
                content_name: anchor.textContent?.trim().slice(0, 100) || 'Phone Call CTA',
                content_category: 'Phone',
                method: 'phone',
                target: window.location.pathname,
            }, 'tel');
        }
    }

    const cartTrigger = event.target.closest('[aria-label="Shopping Cart"]');
    if (cartTrigger) {
        const eventId = HaridwarMeta.generateEventId('cart');
        HaridwarMeta.track('ViewCart', { content_type: 'product' }, eventId, true);
    }
});

export default HaridwarMeta;
