<?php

namespace App\View\Components;

use App\Services\Meta\MetaBrowserEventBag;
use App\Services\Meta\MetaConfigService;
use App\Services\Meta\MetaEventDispatcher;
use App\Services\Meta\MetaUserDataHasher;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\View\Component;

class MetaPixel extends Component
{
    public bool $enabled = false;

    public ?string $pixelId = null;

    public bool $consentRequired = false;

    public bool $consentGranted = true;

    /**
     * @var array<string, string>
     */
    public array $advancedMatching = [];

    /**
     * @var array<int, array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}>
     */
    public array $events = [];

    public function __construct(
        MetaConfigService $config,
        MetaEventDispatcher $dispatcher,
        MetaBrowserEventBag $browserBag,
        MetaUserDataHasher $hasher,
        Request $request
    ) {
        $user = $request->user();

        if (! $config->isBrowserEnabled($user, $request)) {
            return;
        }

        $this->enabled = true;
        $this->pixelId = $config->getPixelId();
        $this->consentRequired = $config->isConsentBannerEnabled();

        if ($this->consentRequired) {
            $consentCookie = $request->cookies->get('hb_cookie_consent') ?? ($_COOKIE['hb_cookie_consent'] ?? null);
            $this->consentGranted = $consentCookie === 'accepted';
        }

        // Queue PageView (browser + optional server-side CAPI) once per HTML render
        $dispatcher->trackPageView($request, $user);

        $this->events = $browserBag->consumeAll();
        $this->advancedMatching = $hasher->buildBrowserAdvancedMatching($user);
    }

    public function render(): View
    {
        return view('components.meta-pixel');
    }
}
