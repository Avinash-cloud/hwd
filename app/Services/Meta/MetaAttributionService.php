<?php

namespace App\Services\Meta;

use App\Models\User;
use Illuminate\Http\Request;

class MetaAttributionService
{
    public const SESSION_KEY = 'meta_attribution';

    protected const UTM_KEYS = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
    ];

    /**
     * Capture fbclid (_fbc), _fbp, and UTM attribution parameters from an incoming web request.
     *
     * Returns a newly generated _fbc value when ?fbclid= is present so middleware can set a first-party cookie.
     */
    public function captureFromRequest(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $sessionData = $request->session()->get(self::SESSION_KEY, []);
        $newFbcCookieValue = null;

        $cookieFbp = $this->sanitizeCookieValue($this->readCookie($request, '_fbp'));
        if ($cookieFbp !== null && $this->isValidMetaCookie($cookieFbp)) {
            $sessionData['fbp'] = $cookieFbp;
        }

        $cookieFbc = $this->sanitizeCookieValue($this->readCookie($request, '_fbc'));
        if ($cookieFbc !== null && $this->isValidMetaCookie($cookieFbc)) {
            $sessionData['fbc'] = $cookieFbc;
        }

        $fbclid = $this->sanitizeFbclid($request->query('fbclid'));
        if ($fbclid !== null) {
            $alreadyMatches = isset($sessionData['fbc']) && str_ends_with((string) $sessionData['fbc'], '.'.$fbclid);
            if (! $alreadyMatches) {
                $timestampMs = (int) round(microtime(true) * 1000);
                $generatedFbc = "fb.1.{$timestampMs}.{$fbclid}";
                $sessionData['fbc'] = $generatedFbc;
                $newFbcCookieValue = $generatedFbc;
            }
        }

        $hasUtm = false;
        foreach (self::UTM_KEYS as $key) {
            $val = $request->query($key);
            if (is_string($val) && trim($val) !== '') {
                $sessionData[$key] = mb_substr(trim($val), 0, 200);
                $hasUtm = true;
            }
        }

        if (empty($sessionData['landing_page']) || $hasUtm || $fbclid !== null) {
            $sessionData['landing_page'] = mb_substr($request->fullUrl(), 0, 1000);
        }

        $request->session()->put(self::SESSION_KEY, $sessionData);

        return $newFbcCookieValue;
    }

    /**
     * Sync latest attribution data onto an authenticated non-admin user record (throttled per session).
     */
    public function syncUserAttribution(?User $user, Request $request): void
    {
        if (! $user || $user->is_admin || ! $request->hasSession()) {
            return;
        }

        $data = $this->getDbAttributionFields($request);
        $updates = [];

        foreach (['meta_fbp', 'meta_fbc', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'landing_page'] as $col) {
            if (! empty($data[$col]) && $user->{$col} !== $data[$col]) {
                $updates[$col] = $data[$col];
            }
        }

        if (! empty($data['meta_client_ip']) && $user->meta_client_ip !== $data['meta_client_ip']) {
            $updates['meta_client_ip'] = $data['meta_client_ip'];
        }
        if (! empty($data['meta_user_agent']) && $user->meta_user_agent !== $data['meta_user_agent']) {
            $updates['meta_user_agent'] = $data['meta_user_agent'];
        }

        if (empty($updates)) {
            return;
        }

        $syncSignature = md5(json_encode($updates) ?: '');
        if ($request->session()->get('meta_user_attribution_hash') === $syncSignature) {
            return;
        }

        try {
            $user->forceFill($updates)->saveQuietly();
            $request->session()->put('meta_user_attribution_hash', $syncSignature);
        } catch (\Throwable) {
            // Do not interrupt user navigation if attribution sync fails
        }
    }

    /**
     * Resolve attribution attributes ready to store on domain models.
     *
     * @return array{
     *     meta_fbp: ?string,
     *     meta_fbc: ?string,
     *     meta_client_ip: ?string,
     *     meta_user_agent: ?string,
     *     utm_source: ?string,
     *     utm_medium: ?string,
     *     utm_campaign: ?string,
     *     utm_content: ?string,
     *     utm_term: ?string,
     *     landing_page: ?string
     * }
     */
    public function getDbAttributionFields(?Request $request = null, ?User $fallbackUser = null): array
    {
        $session = ($request && $request->hasSession()) ? $request->session()->get(self::SESSION_KEY, []) : [];

        $fbp = $this->resolveFbp($request, $session, $fallbackUser);
        $fbc = $this->resolveFbc($request, $session, $fallbackUser);

        return [
            'meta_fbp' => $fbp,
            'meta_fbc' => $fbc,
            'meta_client_ip' => $request?->ip() ?? $fallbackUser?->meta_client_ip,
            'meta_user_agent' => $this->truncateUserAgent($request?->userAgent() ?? $fallbackUser?->meta_user_agent),
            'utm_source' => $session['utm_source'] ?? $fallbackUser?->utm_source,
            'utm_medium' => $session['utm_medium'] ?? $fallbackUser?->utm_medium,
            'utm_campaign' => $session['utm_campaign'] ?? $fallbackUser?->utm_campaign,
            'utm_content' => $session['utm_content'] ?? $fallbackUser?->utm_content,
            'utm_term' => $session['utm_term'] ?? $fallbackUser?->utm_term,
            'landing_page' => $session['landing_page'] ?? $fallbackUser?->landing_page,
        ];
    }

    /**
     * Resolve Meta browser/server matching identifiers (fbp, fbc, client_ip_address, client_user_agent).
     *
     * @return array{fbp: ?string, fbc: ?string, client_ip_address: ?string, client_user_agent: ?string}
     */
    public function resolveTechnicalSignals(?Request $request = null, ?User $user = null, ?object $model = null): array
    {
        $session = ($request && $request->hasSession()) ? $request->session()->get(self::SESSION_KEY, []) : [];

        $fbp = $this->resolveFbp($request, $session, $user, $model);
        $fbc = $this->resolveFbc($request, $session, $user, $model);

        $ip = $request?->ip()
            ?? ($model->meta_client_ip ?? $model->ip_address ?? null)
            ?? $user?->meta_client_ip;

        $ua = $request?->userAgent()
            ?? ($model->meta_user_agent ?? $model->user_agent ?? null)
            ?? $user?->meta_user_agent;

        return [
            'fbp' => $fbp,
            'fbc' => $fbc,
            'client_ip_address' => is_string($ip) && trim($ip) !== '' ? trim($ip) : null,
            'client_user_agent' => is_string($ua) && trim($ua) !== '' ? trim($ua) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    protected function resolveFbp(?Request $request, array $session, ?User $user = null, ?object $model = null): ?string
    {
        $candidates = [
            $request ? $this->readCookie($request, '_fbp') : null,
            $session['fbp'] ?? null,
            $model->meta_fbp ?? null,
            $user?->meta_fbp,
        ];

        foreach ($candidates as $candidate) {
            $clean = $this->sanitizeCookieValue($candidate);
            if ($clean !== null && $this->isValidMetaCookie($clean)) {
                return $clean;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    protected function resolveFbc(?Request $request, array $session, ?User $user = null, ?object $model = null): ?string
    {
        $candidates = [
            $request ? $this->readCookie($request, '_fbc') : null,
            $session['fbc'] ?? null,
            $model->meta_fbc ?? null,
            $user?->meta_fbc,
        ];

        foreach ($candidates as $candidate) {
            $clean = $this->sanitizeCookieValue($candidate);
            if ($clean !== null && $this->isValidMetaCookie($clean)) {
                return $clean;
            }
        }

        return null;
    }

    protected function readCookie(Request $request, string $name): ?string
    {
        $val = $request->cookies->get($name);
        if (is_string($val) && $val !== '') {
            return $val;
        }

        return isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? $_COOKIE[$name] : null;
    }

    protected function sanitizeCookieValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
    }

    protected function sanitizeFbclid(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = preg_replace('/[^A-Za-z0-9._-]/', '', trim($value));

        return $clean !== null && $clean !== '' ? mb_substr($clean, 0, 200) : null;
    }

    protected function isValidMetaCookie(string $value): bool
    {
        return (bool) preg_match('/^fb\.\d+\.\d+\.[A-Za-z0-9._-]+$/', $value);
    }

    protected function truncateUserAgent(?string $ua): ?string
    {
        if ($ua === null || trim($ua) === '') {
            return null;
        }

        return mb_substr(trim($ua), 0, 1000);
    }
}
