<?php

namespace App\Services\Google;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class GoogleConfigService
{
    protected const CACHE_KEY = 'google_tracking_resolved_settings_v1';

    /**
     * Resolve effective Google Analytics, GTM, and Google Ads settings (DB SiteSetting overrides .env defaults).
     *
     * @return array{
     *     enabled: bool,
     *     tag_id: ?string,
     *     ga4_measurement_id: ?string,
     *     ga4_api_secret: ?string,
     *     has_db_api_secret: bool,
     *     ads_conversion_id: ?string,
     *     ads_labels: array{
     *         purchase: ?string,
     *         begin_checkout: ?string,
     *         add_to_cart: ?string,
     *         generate_lead: ?string,
     *         sign_up: ?string,
     *         subscribe: ?string,
     *         contact: ?string
     *     },
     *     enhanced_conversions_enabled: bool,
     *     exclude_admins: bool,
     *     cod_purchase_trigger: string,
     *     consent_banner_enabled: bool,
     *     debug_logging: bool
     * }
     */
    public function getSettings(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function (): array {
            $defaults = [
                'enabled' => (bool) config('services.google_tracking.enabled', false),
                'tag_id' => $this->normalizeString(config('services.google_tracking.tag_id')),
                'ga4_measurement_id' => $this->normalizeString(config('services.google_tracking.ga4_measurement_id')),
                'ga4_api_secret' => $this->normalizeString(config('services.google_tracking.ga4_api_secret')),
                'has_db_api_secret' => false,
                'ads_conversion_id' => $this->normalizeString(config('services.google_tracking.ads_conversion_id')),
                'ads_labels' => [
                    'purchase' => $this->normalizeString(config('services.google_tracking.ads_labels.purchase')),
                    'begin_checkout' => $this->normalizeString(config('services.google_tracking.ads_labels.begin_checkout')),
                    'add_to_cart' => $this->normalizeString(config('services.google_tracking.ads_labels.add_to_cart')),
                    'generate_lead' => $this->normalizeString(config('services.google_tracking.ads_labels.generate_lead')),
                    'sign_up' => $this->normalizeString(config('services.google_tracking.ads_labels.sign_up')),
                    'subscribe' => $this->normalizeString(config('services.google_tracking.ads_labels.subscribe')),
                    'contact' => $this->normalizeString(config('services.google_tracking.ads_labels.contact')),
                ],
                'enhanced_conversions_enabled' => (bool) config('services.google_tracking.enhanced_conversions_enabled', true),
                'exclude_admins' => (bool) config('services.google_tracking.exclude_admins', true),
                'cod_purchase_trigger' => (string) (config('services.google_tracking.cod_purchase_trigger') ?: 'on_order_placed'),
                'consent_banner_enabled' => (bool) config('services.google_tracking.consent_banner_enabled', false),
                'debug_logging' => (bool) config('services.google_tracking.debug_logging', false),
            ];

            try {
                if (! Schema::hasTable('site_settings')) {
                    return $defaults;
                }

                $rows = SiteSetting::whereIn('key', [
                    'google_tracking_enabled',
                    'google_tag_id',
                    'google_ga4_measurement_id',
                    'google_ga4_api_secret_encrypted',
                    'google_ads_conversion_id',
                    'google_ads_purchase_label',
                    'google_ads_begin_checkout_label',
                    'google_ads_add_to_cart_label',
                    'google_ads_lead_label',
                    'google_ads_signup_label',
                    'google_ads_subscribe_label',
                    'google_ads_contact_label',
                    'google_enhanced_conversions_enabled',
                    'google_exclude_admins',
                    'google_cod_purchase_trigger',
                    'google_consent_banner_enabled',
                    'google_tracking_debug_logging',
                ])->pluck('value', 'key');
            } catch (\Throwable) {
                return $defaults;
            }

            if ($rows->has('google_tracking_enabled')) {
                $defaults['enabled'] = $rows->get('google_tracking_enabled') === '1';
            }

            foreach ([
                'google_tag_id' => 'tag_id',
                'google_ga4_measurement_id' => 'ga4_measurement_id',
                'google_ads_conversion_id' => 'ads_conversion_id',
            ] as $dbKey => $settingKey) {
                if ($rows->has($dbKey)) {
                    $val = $this->normalizeString($rows->get($dbKey));
                    if ($val !== null) {
                        $defaults[$settingKey] = $val;
                    }
                }
            }

            if ($rows->has('google_ga4_api_secret_encrypted')) {
                $encrypted = $this->normalizeString($rows->get('google_ga4_api_secret_encrypted'));
                if ($encrypted !== null) {
                    try {
                        $decrypted = $this->normalizeString(Crypt::decryptString($encrypted));
                        if ($decrypted !== null) {
                            $defaults['ga4_api_secret'] = $decrypted;
                            $defaults['has_db_api_secret'] = true;
                        }
                    } catch (\Throwable) {
                        // Ignore corrupted/stale encrypted secret and fall back to env
                    }
                }
            }

            foreach ([
                'google_ads_purchase_label' => 'purchase',
                'google_ads_begin_checkout_label' => 'begin_checkout',
                'google_ads_add_to_cart_label' => 'add_to_cart',
                'google_ads_lead_label' => 'generate_lead',
                'google_ads_signup_label' => 'sign_up',
                'google_ads_subscribe_label' => 'subscribe',
                'google_ads_contact_label' => 'contact',
            ] as $dbKey => $labelKey) {
                if ($rows->has($dbKey)) {
                    $defaults['ads_labels'][$labelKey] = $this->normalizeString($rows->get($dbKey));
                }
            }

            if ($rows->has('google_enhanced_conversions_enabled')) {
                $defaults['enhanced_conversions_enabled'] = $rows->get('google_enhanced_conversions_enabled') === '1';
            }
            if ($rows->has('google_exclude_admins')) {
                $defaults['exclude_admins'] = $rows->get('google_exclude_admins') === '1';
            }
            if ($rows->has('google_cod_purchase_trigger')) {
                $trigger = (string) $rows->get('google_cod_purchase_trigger');
                if (in_array($trigger, ['on_order_placed', 'on_delivered'], true)) {
                    $defaults['cod_purchase_trigger'] = $trigger;
                }
            }
            if ($rows->has('google_consent_banner_enabled')) {
                $defaults['consent_banner_enabled'] = $rows->get('google_consent_banner_enabled') === '1';
            }
            if ($rows->has('google_tracking_debug_logging')) {
                $defaults['debug_logging'] = $rows->get('google_tracking_debug_logging') === '1';
            }

            return $defaults;
        });
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function isEnabled(): bool
    {
        $settings = $this->getSettings();

        return $settings['enabled']
            && ($settings['tag_id'] !== null || $settings['ga4_measurement_id'] !== null || $settings['ads_conversion_id'] !== null);
    }

    public function getTagId(): ?string
    {
        return $this->getSettings()['tag_id'];
    }

    public function isGtmTagId(?string $tagId = null): bool
    {
        $resolved = $tagId ?? $this->getTagId();

        return $resolved !== null && str_starts_with(strtoupper($resolved), 'GTM-');
    }

    public function getPrimaryScriptTagId(): ?string
    {
        $settings = $this->getSettings();

        return $settings['tag_id'] ?? $settings['ga4_measurement_id'] ?? $settings['ads_conversion_id'];
    }

    public function getGa4MeasurementId(): ?string
    {
        $settings = $this->getSettings();
        if ($settings['ga4_measurement_id'] !== null) {
            return $settings['ga4_measurement_id'];
        }

        if ($settings['tag_id'] !== null && str_starts_with(strtoupper($settings['tag_id']), 'G-')) {
            return $settings['tag_id'];
        }

        return null;
    }

    public function getGa4ApiSecret(): ?string
    {
        return $this->getSettings()['ga4_api_secret'];
    }

    public function hasGa4ApiSecret(): bool
    {
        return $this->getGa4ApiSecret() !== null;
    }

    public function hasDatabaseApiSecret(): bool
    {
        return $this->getSettings()['has_db_api_secret'];
    }

    public function isMeasurementProtocolEnabled(): bool
    {
        return $this->isEnabled()
            && $this->getGa4MeasurementId() !== null
            && $this->getGa4ApiSecret() !== null;
    }

    public function getAdsConversionId(): ?string
    {
        $settings = $this->getSettings();
        if ($settings['ads_conversion_id'] !== null) {
            return $settings['ads_conversion_id'];
        }

        if ($settings['tag_id'] !== null && str_starts_with(strtoupper($settings['tag_id']), 'AW-')) {
            return $settings['tag_id'];
        }

        return null;
    }

    /**
     * @return array<string, ?string>
     */
    public function getAdsLabels(): array
    {
        return $this->getSettings()['ads_labels'];
    }

    public function getAdsSendTo(string $eventKey): ?string
    {
        $adsId = $this->getAdsConversionId();
        $label = $this->getAdsLabels()[$eventKey] ?? null;

        if ($adsId === null || $label === null) {
            return null;
        }

        return "{$adsId}/{$label}";
    }

    public function isEnhancedConversionsEnabled(): bool
    {
        return $this->getSettings()['enhanced_conversions_enabled'];
    }

    public function shouldExcludeAdmins(): bool
    {
        return $this->getSettings()['exclude_admins'];
    }

    public function getCodPurchaseTrigger(): string
    {
        return $this->getSettings()['cod_purchase_trigger'];
    }

    public function isConsentBannerEnabled(): bool
    {
        return $this->getSettings()['consent_banner_enabled'];
    }

    public function isDebugLogging(): bool
    {
        return $this->getSettings()['debug_logging'];
    }

    public function getQueueConnection(): string
    {
        $custom = config('services.google_tracking.queue_connection');

        return $custom ? (string) $custom : (string) config('queue.default', 'database');
    }

    public function isBrowserEnabled(?User $user = null, ?Request $request = null): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        if ($request && $this->isInternalOrExcludedRoute($request)) {
            return false;
        }

        if ($this->shouldExcludeAdmins() && $user?->is_admin) {
            return false;
        }

        return true;
    }

    public function shouldTrackStorefrontUser(?User $user = null, ?Request $request = null): bool
    {
        return $this->isBrowserEnabled($user, $request);
    }

    public function isInternalOrExcludedRoute(Request $request): bool
    {
        return $request->is('admin', 'admin/*', 'webhooks/*', 'feeds/*', 'up', '404', '500');
    }

    protected function normalizeString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
