const ECOMMERCE_PARAM_KEYS = new Set([
    'currency',
    'value',
    'transaction_id',
    'tax',
    'shipping',
    'coupon',
    'payment_type',
    'item_list_id',
    'item_list_name',
    'items',
]);

function getConfig() {
    return window.__GOOGLE_TRACKING_CONFIG__ || { enabled: false };
}

function getTrackedIds() {
    window.__GOOGLE_TRACKED_EVENT_IDS__ = window.__GOOGLE_TRACKED_EVENT_IDS__ || {};
    return window.__GOOGLE_TRACKED_EVENT_IDS__;
}

function ensureGtag() {
    window.dataLayer = window.dataLayer || [];
    if (typeof window.gtag !== 'function') {
        window.gtag = function () {
            window.dataLayer.push(arguments);
        };
    }
}

export const HaridwarGoogle = {
    isEnabled() {
        return Boolean(getConfig().enabled);
    },

    generateEventId(prefix = 'ga') {
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            return `${prefix}_${crypto.randomUUID()}`;
        }

        return `${prefix}_${Date.now()}_${Math.random().toString(36).slice(2, 12)}`;
    },

    /**
     * Push a GA4 / Google Ads event to dataLayer (for GTM) and fire gtag (when GA4/Ads IDs are configured).
     */
    track(eventName, params = {}, eventId = null, adsKey = null, userData = null) {
        const cfg = getConfig();
        if (!cfg.enabled || !eventName) {
            return null;
        }

        const resolvedId = eventId || this.generateEventId('ga');
        const tracked = getTrackedIds();
        if (tracked[resolvedId]) {
            return resolvedId;
        }
        tracked[resolvedId] = true;

        ensureGtag();

        const cleanParams = (params && typeof params === 'object' && !Array.isArray(params)) ? params : {};
        const cleanUserData = (userData && typeof userData === 'object' && !Array.isArray(userData) && Object.keys(userData).length > 0)
            ? userData
            : null;

        try {
            if (cfg.enhancedConversions && cleanUserData) {
                window.gtag('set', 'user_data', cleanUserData);
            }

            const hasEcommerce = Boolean(cleanParams.items || cleanParams.transaction_id || cleanParams.item_list_id);
            const dataLayerEntry = {
                event: eventName,
                event_id: resolvedId,
            };

            if (cleanUserData) {
                dataLayerEntry.user_data = cleanUserData;
            }

            if (hasEcommerce) {
                window.dataLayer.push({ ecommerce: null });
                const ecom = {};
                Object.keys(cleanParams).forEach((key) => {
                    if (ECOMMERCE_PARAM_KEYS.has(key)) {
                        ecom[key] = cleanParams[key];
                    } else {
                        dataLayerEntry[key] = cleanParams[key];
                    }
                });
                dataLayerEntry.ecommerce = ecom;
            } else {
                Object.assign(dataLayerEntry, cleanParams);
            }

            window.dataLayer.push(dataLayerEntry);

            if (cfg.ga4Id) {
                window.gtag('event', eventName, cleanParams);
            }

            if (cfg.adsId && adsKey && cfg.adsLabels && cfg.adsLabels[adsKey]) {
                const convPayload = {
                    send_to: `${cfg.adsId}/${cfg.adsLabels[adsKey]}`,
                };
                if (typeof cleanParams.value !== 'undefined') {
                    convPayload.value = cleanParams.value;
                }
                if (cleanParams.currency) {
                    convPayload.currency = cleanParams.currency;
                }
                if (cleanParams.transaction_id) {
                    convPayload.transaction_id = cleanParams.transaction_id;
                }
                window.gtag('event', 'conversion', convPayload);
            }
        } catch (err) {
            if (window.console && console.debug) {
                console.debug('Google tracking event failed:', err);
            }
        }

        return resolvedId;
    },

    /**
     * Fire a server-prepared google_event payload returned from JSON endpoints.
     */
    trackServerPrepared(googleEvent) {
        if (!googleEvent || !googleEvent.event_name) {
            return null;
        }

        return this.track(
            googleEvent.event_name,
            googleEvent.params || {},
            googleEvent.event_id || null,
            googleEvent.ads_key || null,
            googleEvent.user_data || null
        );
    },

    grantConsent() {
        ensureGtag();
        window.gtag('consent', 'update', {
            ad_storage: 'granted',
            ad_user_data: 'granted',
            ad_personalization: 'granted',
            analytics_storage: 'granted',
        });
        window.dataLayer.push({ event: 'cookie_consent_granted' });
        const cfg = getConfig();
        if (cfg) {
            cfg.consentGranted = true;
        }
    },

    revokeConsent() {
        ensureGtag();
        window.gtag('consent', 'update', {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
        });
        window.dataLayer.push({ event: 'cookie_consent_revoked' });
        const cfg = getConfig();
        if (cfg) {
            cfg.consentGranted = false;
        }
    },
};

window.HaridwarGoogle = HaridwarGoogle;

// Delegated tracking for WhatsApp / Phone contact clicks (Google Ads lead/contact conversions) & cart drawer view
document.addEventListener('click', (event) => {
    const anchor = event.target.closest('a[href]');
    if (anchor) {
        const href = anchor.getAttribute('href') || '';
        if (href.includes('wa.me/') || href.includes('api.whatsapp.com')) {
            HaridwarGoogle.track('generate_lead', {
                lead_type: 'whatsapp_click',
                method: 'whatsapp',
                content_name: anchor.textContent?.trim().slice(0, 100) || 'WhatsApp CTA',
                page_path: window.location.pathname,
            }, null, 'contact');
        } else if (href.startsWith('tel:')) {
            HaridwarGoogle.track('generate_lead', {
                lead_type: 'phone_click',
                method: 'phone',
                content_name: anchor.textContent?.trim().slice(0, 100) || 'Phone Call CTA',
                page_path: window.location.pathname,
            }, null, 'contact');
        }
    }

    const cartTrigger = event.target.closest('[aria-label="Shopping Cart"]');
    if (cartTrigger) {
        HaridwarGoogle.track('view_cart', {
            currency: 'INR',
            source: 'cart_drawer',
        });
    }
});

export default HaridwarGoogle;
