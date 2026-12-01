<?php

namespace App\Services\Google;

use Illuminate\Http\Request;

class GoogleAttributionService
{
    public const SESSION_KEY = 'google_attribution';

    protected const CLICK_ID_PARAMS = [
        'gclid',
        'gbraid',
        'wbraid',
    ];

    /**
     * Capture Google Ads click IDs (gclid, gbraid, wbraid) and GA4 _ga client ID from the request.
     */
    public function captureFromRequest(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $sessionData = $request->session()->get(self::SESSION_KEY, []);
        $newGclidCookie = null;

        foreach (self::CLICK_ID_PARAMS as $param) {
            $value = $this->sanitizeClickId($request->query($param));
            if ($value !== null) {
                $sessionData[$param] = $value;
                if ($param === 'gclid') {
                    $newGclidCookie = $value;
                }
            }
        }

        $cookieGclid = $this->sanitizeClickId($this->readCookie($request, 'hb_gclid'));
        if (empty($sessionData['gclid']) && $cookieGclid !== null) {
            $sessionData['gclid'] = $cookieGclid;
        }

        $gaClientId = $this->extractGaClientIdFromCookie($this->readCookie($request, '_ga'));
        if ($gaClientId !== null) {
            $sessionData['ga_client_id'] = $gaClientId;
        }

        $request->session()->put(self::SESSION_KEY, $sessionData);

        return $newGclidCookie;
    }

    /**
     * Resolve Google Ads click IDs and GA4 client ID for Measurement Protocol or attribution.
     *
     * @return array{
     *     gclid: ?string,
     *     gbraid: ?string,
     *     wbraid: ?string,
     *     ga_client_id: ?string
     * }
     */
    public function getAttributionContext(?Request $request = null): array
    {
        $session = ($request && $request->hasSession()) ? $request->session()->get(self::SESSION_KEY, []) : [];

        return [
            'gclid' => $session['gclid'] ?? $this->sanitizeClickId($this->readCookie($request, 'hb_gclid')),
            'gbraid' => $session['gbraid'] ?? null,
            'wbraid' => $session['wbraid'] ?? null,
            'ga_client_id' => $this->extractGaClientIdFromCookie($this->readCookie($request, '_ga'))
                ?? ($session['ga_client_id'] ?? null),
        ];
    }

    public function extractGaClientIdFromCookie(?string $gaCookie): ?string
    {
        if ($gaCookie === null || trim($gaCookie) === '') {
            return null;
        }

        // Standard GA4 _ga cookie format: GA1.1.1234567890.1700000000
        if (preg_match('/^GA\d+\.\d+\.(\d+\.\d+)$/', trim($gaCookie), $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    protected function readCookie(?Request $request, string $name): ?string
    {
        if (! $request) {
            return null;
        }

        $val = $request->cookies->get($name);
        if (is_string($val) && $val !== '') {
            return $val;
        }

        if (isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) && $_COOKIE[$name] !== '') {
            return $_COOKIE[$name];
        }

        return null;
    }

    protected function sanitizeClickId(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > 200) {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9._-]+$/', $trimmed) !== 1) {
            return null;
        }

        return $trimmed;
    }
}
