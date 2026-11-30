<?php

namespace App\Services\Meta;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class MetaConfigService
{
    protected const CACHE_KEY = 'meta_pixel_resolved_settings_v1';

    /**
     * Resolve effective Meta Pixel & CAPI settings (DB SiteSetting overrides .env defaults).
     *
     * @return array{
     *     pixel_enabled: bool,
     *     pixel_id: ?string,
     *     capi_enabled: bool,
     *     capi_access_token: ?string,
     *     has_db_token: bool,
     *     test_event_code: ?string,
     *     graph_api_version: string,
     *     capi_pageview_enabled: bool,
     *     exclude_admins: bool,
     *     cod_purchase_trigger: string,
     *     recurring_event_mode: string,
     *     consent_banner_enabled: bool,
     *     debug_logging: bool
     * }
     */
    public function getSettings(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function (): array {
            $defaults = [
                'pixel_enabled' => (bool) config('services.meta.pixel_enabled', false),
                'pixel_id' => $this->normalizeString(config('services.meta.pixel_id')),
                'capi_enabled' => (bool) config('services.meta.capi_enabled', true),
                'capi_access_token' => $this->normalizeString(config('services.meta.capi_access_token')),
                'has_db_token' => false,
                'test_event_code' => $this->normalizeString(config('services.meta.test_event_code')),
                'graph_api_version' => (string) (config('services.meta.graph_api_version') ?: 'v22.0'),
                'capi_pageview_enabled' => (bool) config('services.meta.capi_pageview_enabled', false),
                'exclude_admins' => (bool) config('services.meta.exclude_admins', true),
                'cod_purchase_trigger' => (string) (config('services.meta.cod_purchase_trigger') ?: 'on_order_placed'),
                'recurring_event_mode' => (string) (config('services.meta.recurring_event_mode') ?: 'purchase'),
                'consent_banner_enabled' => (bool) config('services.meta.consent_banner_enabled', false),
                'debug_logging' => (bool) config('services.meta.debug_logging', false),
            ];

            try {
                if (! Schema::hasTable('site_settings')) {
                    return $defaults;
                }

                $rows = SiteSetting::whereIn('key', [
                    'meta_pixel_enabled',
                    'meta_pixel_id',
                    'meta_capi_enabled',
                    'meta_capi_access_token_encrypted',
                    'meta_test_event_code',
                    'meta_graph_api_version',
                    'meta_capi_pageview_enabled',
                    'meta_exclude_admins',
                    'meta_cod_purchase_trigger',
                    'meta_recurring_event_mode',
                    'meta_consent_banner_enabled',
                    'meta_debug_logging',
                ])->pluck('value', 'key');
            } catch (\Throwable) {
                return $defaults;
            }

            if ($rows->has('meta_pixel_enabled')) {
                $defaults['pixel_enabled'] = $rows->get('meta_pixel_enabled') === '1';
            }
            if ($rows->has('meta_pixel_id')) {
                $dbPixel = $this->normalizeString($rows->get('meta_pixel_id'));
                if ($dbPixel !== null) {
                    $defaults['pixel_id'] = $dbPixel;
                }
            }
            if ($rows->has('meta_capi_enabled')) {
                $defaults['capi_enabled'] = $rows->get('meta_capi_enabled') === '1';
            }
            if ($rows->has('meta_capi_access_token_encrypted')) {
                $encrypted = $this->normalizeString($rows->get('meta_capi_access_token_encrypted'));
                if ($encrypted !== null) {
                    try {
                        $decrypted = $this->normalizeString(Crypt::decryptString($encrypted));
                        if ($decrypted !== null) {
                            $defaults['capi_access_token'] = $decrypted;
                            $defaults['has_db_token'] = true;
                        }
                    } catch (\Throwable) {
                        // Ignore corrupted/stale encrypted token and fall back to env
                    }
                }
            }
            if ($rows->has('meta_test_event_code')) {
                $defaults['test_event_code'] = $this->normalizeString($rows->get('meta_test_event_code'));
            }
            if ($rows->has('meta_graph_api_version')) {
                $ver = $this->normalizeString($rows->get('meta_graph_api_version'));
                if ($ver !== null) {
                    $defaults['graph_api_version'] = $ver;
                }
            }
            if ($rows->has('meta_capi_pageview_enabled')) {
                $defaults['capi_pageview_enabled'] = $rows->get('meta_capi_pageview_enabled') === '1';
            }
            if ($rows->has('meta_exclude_admins')) {
                $defaults['exclude_admins'] = $rows->get('meta_exclude_admins') === '1';
            }
            if ($rows->has('meta_cod_purchase_trigger')) {
                $trigger = (string) $rows->get('meta_cod_purchase_trigger');
                if (in_array($trigger, ['on_order_placed', 'on_delivered'], true)) {
                    $defaults['cod_purchase_trigger'] = $trigger;
                }
            }
            if ($rows->has('meta_recurring_event_mode')) {
                $mode = (string) $rows->get('meta_recurring_event_mode');
                if (in_array($mode, ['purchase', 'custom', 'disabled'], true)) {
                    $defaults['recurring_event_mode'] = $mode;
                }
            }
            if ($rows->has('meta_consent_banner_enabled')) {
                $defaults['consent_banner_enabled'] = $rows->get('meta_consent_banner_enabled') === '1';
            }
            if ($rows->has('meta_debug_logging')) {
                $defaults['debug_logging'] = $rows->get('meta_debug_logging') === '1';
            }

            return $defaults;
        });
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function isPixelEnabled(): bool
    {
        $settings = $this->getSettings();

        return $settings['pixel_enabled'] && $settings['pixel_id'] !== null;
    }

    public function getPixelId(): ?string
    {
        return $this->getSettings()['pixel_id'];
    }

    public function getAccessToken(): ?string
    {
        return $this->getSettings()['capi_access_token'];
    }

    public function hasAccessToken(): bool
    {
        return $this->getAccessToken() !== null;
    }

    public function hasDatabaseToken(): bool
    {
        return $this->getSettings()['has_db_token'];
    }

    public function isCapiEnabled(): bool
    {
        $settings = $this->getSettings();

        return $this->isPixelEnabled()
            && $settings['capi_enabled']
            && $settings['capi_access_token'] !== null;
    }

    public function getTestEventCode(): ?string
    {
        return $this->getSettings()['test_event_code'];
    }

    public function getGraphApiVersion(): string
    {
        return $this->getSettings()['graph_api_version'];
    }

    public function isCapiPageViewEnabled(): bool
    {
        return $this->getSettings()['capi_pageview_enabled'];
    }

    public function shouldExcludeAdmins(): bool
    {
        return $this->getSettings()['exclude_admins'];
    }

    public function getCodPurchaseTrigger(): string
    {
        return $this->getSettings()['cod_purchase_trigger'];
    }

    public function getRecurringEventMode(): string
    {
        return $this->getSettings()['recurring_event_mode'];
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
        $custom = config('services.meta.queue_connection');

        return $custom ? (string) $custom : (string) config('queue.default', 'database');
    }

    /**
     * Determine whether browser Meta Pixel should render for this request/user.
     */
    public function isBrowserEnabled(?User $user = null, ?Request $request = null): bool
    {
        if (! $this->isPixelEnabled()) {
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

    /**
     * Determine whether an interactive storefront request should fire tracking events.
     */
    public function shouldTrackStorefrontUser(?User $user = null, ?Request $request = null): bool
    {
        if (! $this->isPixelEnabled()) {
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
