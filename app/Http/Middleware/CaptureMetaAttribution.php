<?php

namespace App\Http\Middleware;

use App\Services\Meta\MetaAttributionService;
use App\Services\Meta\MetaConfigService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureMetaAttribution
{
    public function __construct(
        protected MetaAttributionService $attribution,
        protected MetaConfigService $config
    ) {}

    /**
     * Capture fbclid / _fbp / _fbc / UTM attribution on storefront web requests.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $newFbc = null;

        if (! $this->config->isInternalOrExcludedRoute($request)) {
            $newFbc = $this->attribution->captureFromRequest($request);

            $user = $request->user();
            if ($user && ! $user->is_admin) {
                $this->attribution->syncUserAttribution($user, $request);
            }
        }

        /** @var Response $response */
        $response = $next($request);

        if ($newFbc !== null) {
            // Attach 90-day first-party _fbc cookie (excluded from EncryptCookies so browser JS and server share it)
            $response->headers->setCookie(
                cookie(
                    name: '_fbc',
                    value: $newFbc,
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
