<?php

namespace App\View\Components;

use App\Services\Google\GoogleBrowserEventBag;
use App\Services\Google\GoogleConfigService;
use App\Services\Google\GoogleEcommerceHelper;
use App\Services\Meta\MetaUserDataHasher;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\View\Component;

class GoogleAnalytics extends Component
{
    public bool $enabled = false;

    public ?string $tagId = null;

    public bool $isGtm = false;

    public ?string $scriptUrl = null;

    public ?string $ga4Id = null;

    public ?string $adsId = null;

    /**
     * @var array<string, string>
     */
    public array $adsLabels = [];

    public bool $enhancedConversions = true;

    public bool $consentRequired = false;

    public bool $consentGranted = true;

    /**
     * @var array<string, mixed>
     */
    public array $initialUserData = [];

    /**
     * @var array<int, array{
     *     event_name: string,
     *     event_id: string,
     *     params: array<string, mixed>,
     *     ads_key: ?string,
     *     user_data: array<string, mixed>
     * }>
     */
    public array $events = [];

    public function __construct(
        GoogleConfigService $config,
        GoogleBrowserEventBag $browserBag,
        GoogleEcommerceHelper $ecommerceHelper,
        MetaUserDataHasher $userHasher,
        Request $request
    ) {
        $user = $request->user();

        if (! $config->isBrowserEnabled($user, $request)) {
            return;
        }

        $tagId = $config->getPrimaryScriptTagId();
        if (! $tagId) {
            return;
        }

        $this->enabled = true;
        $this->tagId = $tagId;
        $this->isGtm = $config->isGtmTagId($tagId);
        $this->scriptUrl = $this->isGtm
            ? 'https://www.googletagmanager.com/gtm.js?id='.urlencode($tagId)
            : 'https://www.googletagmanager.com/gtag/js?id='.urlencode($tagId);

        $this->ga4Id = $config->getGa4MeasurementId();
        $this->adsId = $config->getAdsConversionId();
        $this->adsLabels = array_filter($config->getAdsLabels(), static fn (?string $v): bool => $v !== null && $v !== '');
        $this->enhancedConversions = $config->isEnhancedConversionsEnabled();
        $this->consentRequired = $config->isConsentBannerEnabled();

        if ($this->consentRequired) {
            $consentCookie = $request->cookies->get('hb_cookie_consent') ?? ($_COOKIE['hb_cookie_consent'] ?? null);
            $this->consentGranted = $consentCookie === 'accepted';
        }

        $this->events = $browserBag->consumeAll();

        if ($this->enhancedConversions && $user && ! $user->is_admin) {
            $this->initialUserData = $ecommerceHelper->buildEnhancedUserData(
                $userHasher->extractFromUser($user)
            );
        }
    }

    public function render(): View
    {
        return view('components.google-analytics');
    }
}
