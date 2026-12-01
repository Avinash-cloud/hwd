@inject('metaConfig', 'App\Services\Meta\MetaConfigService')
@inject('googleConfig', 'App\Services\Google\GoogleConfigService')
@php
    $consentRequiresPrompt = ($metaConfig->isBrowserEnabled(auth()->user(), request()) && $metaConfig->isConsentBannerEnabled())
        || ($googleConfig->isBrowserEnabled(auth()->user(), request()) && $googleConfig->isConsentBannerEnabled());
    $showConsentBanner = $consentRequiresPrompt
        && ! in_array(request()->cookies->get('hb_cookie_consent') ?? ($_COOKIE['hb_cookie_consent'] ?? null), ['accepted', 'declined'], true);
@endphp

@if ($showConsentBanner)
    <div x-data="{ visible: true }"
         x-show="visible"
         x-cloak
         class="fixed bottom-4 inset-x-4 sm:left-auto sm:right-6 sm:max-w-md z-50 bg-[#25050A] text-amber-50 border border-amber-500/40 rounded-2xl shadow-2xl p-4 sm:p-5 text-xs">
        <div class="space-y-3">
            <div class="flex items-start gap-2.5">
                <span class="text-amber-400 text-base shrink-0">🪔</span>
                <div>
                    <h4 class="font-serif font-bold text-amber-200 text-sm">Privacy &amp; Cookie Preferences</h4>
                    <p class="text-amber-100/85 mt-1 leading-relaxed">
                        We use essential cookies and analytics measurement technologies to improve your sacred shopping experience and deliver relevant spiritual offerings. See our
                        <a href="{{ route('privacy') }}" class="text-amber-300 underline font-semibold hover:text-white">Privacy Policy</a>.
                    </p>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button"
                        @click="window.HaridwarMeta?.revokeConsent(); window.HaridwarGoogle?.revokeConsent(); visible = false;"
                        class="px-3.5 py-2 rounded-xl border border-amber-400/30 text-amber-200 hover:bg-white/10 font-semibold transition cursor-pointer">
                    Essential Only
                </button>
                <button type="button"
                        @click="window.HaridwarMeta?.grantConsent(); window.HaridwarGoogle?.grantConsent(); visible = false;"
                        class="px-4 py-2 rounded-xl bg-[#D97706] hover:bg-[#F97316] text-white font-bold shadow-sm transition cursor-pointer">
                    Accept All
                </button>
            </div>
        </div>
    </div>
@endif
