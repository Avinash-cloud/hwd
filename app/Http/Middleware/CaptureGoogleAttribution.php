<?php

namespace App\Http\Middleware;

use App\Services\Google\GoogleAttributionService;
use App\Services\Google\GoogleConfigService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureGoogleAttribution
{
    public function __construct(
        protected GoogleAttributionService $attribution,
        protected GoogleConfigService $config
    ) {}

    /**
     * Capture Google Ads click IDs (gclid, gbraid, wbraid) and GA4 _ga client ID on storefront requests.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $newGclid = null;

        if (! $this->config->isInternalOrExcludedRoute($request)) {
            $newGclid = $this->attribution->captureFromRequest($request);
        }

        /** @var Response $response */
        $response = $next($request);

        if ($newGclid !== null) {
            $response->headers->setCookie(
                cookie(
                    name: 'hb_gclid',
                    value: $newGclid,
                    minutes: 60 * 24 * 90,
                    path: '/',
                    domain: config('session.domain'),
                    secure: $request->isSecure(),
                    httpOnly: false,
                    raw: false,
                    sameSite: 'lax'
                )
            );
        }

        return $response;
    }
}
