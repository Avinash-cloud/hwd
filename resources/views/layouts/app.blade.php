<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth h-full overflow-x-hidden">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Haridwar Bliss') }} - Sacred Haridwar Gangajal & Vedic Essentials</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link
        href="https://fonts.bunny.net/css?family=bebas-neue:400|poppins:400,500,600,700,800|figtree:400,500,600,700,800&display=swap"
        rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.cdnfonts.com/css/liberation-serif" rel="stylesheet">

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-meta-pixel />
    <x-google-analytics />
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
</head>

<body
    class="font-sans text-white antialiased min-h-full flex flex-col selection:bg-[#881337] selection:text-white overflow-x-hidden w-full max-w-full">
    @inject('googleTrackingConfig', 'App\Services\Google\GoogleConfigService')
    @if ($googleTrackingConfig->isBrowserEnabled(auth()->user(), request()) && $googleTrackingConfig->isGtmTagId())
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ urlencode($googleTrackingConfig->getPrimaryScriptTagId()) }}"
        height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    @endif
    @include('layouts.navigation')

    <!-- Flash Messages -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full mt-4">
        @if (session('success'))
            <div
                class="rounded-xl bg-[#0369A1]/10 border border-[#0369A1]/30 p-4 mb-4 text-sm text-[#0369A1] flex items-center gap-3 shadow-xs">
                <svg class="w-5 h-5 text-[#0369A1] shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                        clip-rule="evenodd" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('warning'))
            <div
                class="rounded-xl bg-[#D97706]/10 border border-[#D97706]/30 p-4 mb-4 text-sm text-[#D97706] flex items-center gap-3 shadow-xs">
                <svg class="w-5 h-5 text-[#D97706] shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd"
                        d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                        clip-rule="evenodd" />
                </svg>
                <span>{{ session('warning') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div
                class="rounded-xl bg-[#991B1B]/10 border border-[#991B1B]/30 p-4 mb-4 text-sm text-[#991B1B] flex items-center gap-3 shadow-xs">
                <svg class="w-5 h-5 text-[#991B1B] shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                        clip-rule="evenodd" />
                </svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if (session('info'))
            <div
                class="rounded-xl bg-[#0369A1]/10 border border-[#0369A1]/30 p-4 mb-4 text-sm text-[#0369A1] flex items-center gap-3 shadow-xs">
                <svg class="w-5 h-5 text-[#0369A1] shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd"
                        d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                        clip-rule="evenodd" />
                </svg>
                <span>{{ session('info') }}</span>
            </div>
        @endif
    </div>

    <!-- Page Heading -->
    @isset($header)
        <header class="bg-white border-b border-[#D97706]/20">
            <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                {{ $header }}
            </div>
        </header>
    @endisset

    <!-- Page Content -->
    <main class="flex-grow w-full max-w-full overflow-x-hidden">
        {{ $slot }}
    </main>

    <!-- Sacred Footer -->
    <footer
        class="bg-gradient-to-b from-[#4A0E17] via-[#380B12] to-[#25050A] text-amber-100/90 border-t border-amber-600/30 mt-20 pt-16 pb-12">
        <div class="container max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-4 gap-10 pb-12 border-b border-amber-900/50">
                <!-- Col 1: Brand & Origin -->
                <div class="space-y-4">
                    <div class="flex items-center gap-3">
                        <!-- <x-application-logo class="w-12 h-12 rounded-xl object-cover ring-1 ring-white/10" /> -->
                        <div>
                            <img src="{{ asset('/images/BluBliss-logo-2-nonbg.png') }}" alt="Blu Bliss Logo" class="h-28 w-auto brightness-200 drop-shadow-lg">
                            <span class="block text-sm font-medium tracking-wider text-amber-300 uppercase">HARIDWAR
                                BLISS FOOD & BEVERAGES PVT. LTD.</span>
                            <span class="block text-xs text-amber-200/70 ">CIN: U11040UT2025PTC019429</span>
                        </div>
                    </div>
                    <p class="text-sm text-amber-200/80 leading-relaxed">
                        Experience the divine purity of Haridwar Gangajal, collected at Brahma Muhurta, alongside Vedic
                        Puja Essentials — delivered directly from the holy ghats to your sacred altar.

                    </p>
                    <div class="text-xs text-amber-200/90 flex items-start gap-1.5">
                        <svg class="w-4 h-4 shrink-0 text-[#D97706] mt-0.5" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>G-46, Shivalik Nagar, BHEL, Ranipur More, Haridwar, Uttarakhand, India - 249403</span>
                    </div>
                </div>

                <!-- Col 2: Quick Links -->
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-widest text-amber-400 mb-4 font-mono">Sacred
                        Offerings</h4>
                    <ul class="space-y-2.5 text-sm">
                        <li><a href="{{ route('products.index', ['type' => 'puja-essentials']) }}"
                                class="hover:text-white transition">Blu Bliss Gangajal </a></li>
                        <li><a href="{{ route('products.index', ['type' => 'puja-essentials']) }}"
                                class="hover:text-white transition">Brass Puja Bell </a></li>
                        <li><a href="{{ route('products.index', ['category' => 'puja-essentials']) }}"
                                class="hover:text-white transition">Gulab Jal </a></li>
                        <li><a href="{{ route('products.index', ['category' => 'puja-essentials']) }}"
                                class="hover:text-white transition">Brass Puja Combo</a></li>
                        <li><a href="{{ route('products.index', ['category' => 'puja-essentials']) }}"
                                class="hover:text-white transition">Attar </a></li>
                    </ul>
                </div>

                <!-- Col 3: Membership & Verification -->
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-widest text-amber-400 mb-4 font-mono">Devotee Care
                    </h4>
                    <ul class="space-y-2.5 text-sm">
                        <li><a href="{{ route('online-puja') }}"
                                class="text-amber-300 font-semibold hover:text-white transition">🪔 Online Puja & Vedic
                                Rituals</a></li>
                        <li><a href="{{ route('blogs.index') }}"
                                class="text-amber-300 font-medium hover:text-white transition">Spiritual Blogs &
                                Wisdom</a></li>
                        <li><a href="{{ route('gallery.index') }}"
                                class="text-amber-300 font-medium hover:text-white transition">Sacred Haridwar
                                Gallery</a></li>
                        <li><a href="{{ route('membership.join') }}"
                                class="text-amber-300 font-bold hover:text-white transition">🌟 5-Year Sacred
                                Membership</a></li>
                        <li><a href="{{ route('about') }}"
                                class="text-amber-300 font-medium hover:text-white transition">About Us (Our Sacred
                                Sanctity)</a></li>
                        <li><a href="{{ route('why-choose-us') }}" class="hover:text-white transition">Why Choose
                                Blu Bliss</a></li>
                        <li><a href="{{ route('verify.batch', 'HB-VERIFY-2026-SAMPLE') }}"
                                class="hover:text-white transition">Batch QR Verification & Lab Tests</a></li>
                        <li><a href="{{ route('faqs') }}" class="hover:text-white transition">Frequently Asked
                                Questions</a></li>
                        <li><a href="{{ route('contact') }}" class="hover:text-white transition">Contact Haridwar
                                Headquarters</a></li>
                    </ul>
                </div>

                <!-- Col 4: Contact & Sanctity Assurance -->
                <div class="space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-widest text-amber-400 mb-4 font-mono">Sanctity
                        Assurance</h4>
                    <div class="bg-[#5C1521]/70 p-4 rounded-xl border border-amber-500/30 space-y-2">
                        <div class="flex items-center gap-2 text-xs font-bold text-amber-300">
                            <svg class="w-4 h-4 text-sky-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                    clip-rule="evenodd" />
                            </svg>
                            <span> Hermetically Sealed</span>
                        </div>
                        <p class="text-xs text-amber-200/80 leading-normal">
                            Untouched by human hands from sacred collection to tamper-evident capping. Every shipment
                            includes a verifiable batch QR code.
                        </p>
                    </div>
                    <div class="text-xs text-amber-200/90 space-y-1.5">
                        <div>Phone: <a href="tel:+917042482555"
                                class="text-amber-300 hover:underline font-mono font-bold">+91 7042482555</a></div>
                        <div>Email: <a href="mailto:sales@haridwarbliss.com"
                                class="text-amber-300 hover:underline break-all">sales@haridwarbliss.com</a>
                        </div>
                    </div>

                    <!-- Social Media Links (Right Side) -->
                    <div class="pt-2">
                        <span class="block text-xs font-bold uppercase tracking-widest text-amber-400 mb-2 font-mono">Connect With Us</span>
                        <div class="flex items-center gap-3">
                            <a href="https://www.facebook.com/profile.php?id=61596766471785"
                                target="_blank" rel="noopener noreferrer"
                                class="w-9 h-9 rounded-full bg-[#5C1521]/80 hover:bg-[#1877F2] border border-amber-500/30 hover:border-[#1877F2] flex items-center justify-center text-amber-200 hover:text-white transition-all duration-200 shadow-xs hover:scale-105"
                                aria-label="Follow Blu Bliss on Facebook" title="Facebook">
                                <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z" clip-rule="evenodd" />
                                </svg>
                            </a>
                            <a href="https://www.instagram.com/bluebliss_gangajal/"
                                target="_blank" rel="noopener noreferrer"
                                class="w-9 h-9 rounded-full bg-[#5C1521]/80 hover:bg-gradient-to-tr hover:from-[#f9ce34] hover:via-[#ee2a7b] hover:to-[#6228d7] border border-amber-500/30 hover:border-transparent flex items-center justify-center text-amber-200 hover:text-white transition-all duration-200 shadow-xs hover:scale-105"
                                aria-label="Follow Blu Bliss on Instagram" title="Instagram">
                                <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M12.315 2c2.43 0 2.784.013 3.808.06 1.064.049 1.791.218 2.427.465a4.902 4.902 0 011.772 1.153 4.902 4.902 0 011.153 1.772c.247.636.416 1.363.465 2.427.048 1.067.06 1.407.06 4.123v.08c0 2.643-.012 2.987-.06 4.043-.049 1.064-.218 1.791-.465 2.427a4.902 4.902 0 01-1.153 1.772 4.902 4.902 0 01-1.772 1.153c-.636.247-1.363.416-2.427.465-1.067.048-1.407.06-4.123.06h-.08c-2.643 0-2.987-.012-4.043-.06-1.064-.049-1.791-.218-2.427-.465a4.902 4.902 0 01-1.772-1.153 4.902 4.902 0 01-1.153-1.772c-.247-.636-.416-1.363-.465-2.427-.047-1.024-.06-1.379-.06-3.808v-.63c0-2.43.013-2.784.06-3.808.049-1.064.218-1.791.465-2.427a4.902 4.902 0 011.153-1.772A4.902 4.902 0 015.45 2.525c.636-.247 1.363-.416 2.427-.465C8.901 2.013 9.256 2 11.685 2h.63zm-.081 1.802h-.468c-2.456 0-2.784.011-3.807.058-.975.045-1.504.207-1.857.344-.467.182-.8.398-1.15.748-.35.35-.566.683-.748 1.15-.137.353-.3.882-.344 1.857-.047 1.023-.058 1.351-.058 3.807v.468c0 2.456.011 2.784.058 3.807.045.975.207 1.504.344 1.857.182.466.399.8.748 1.15.35.35.683.566 1.15.748.353.137.882.3 1.857.344 1.054.048 1.37.058 4.041.058h.08c2.597 0 2.917-.01 3.96-.058.976-.045 1.505-.207 1.858-.344.466-.182.8-.398 1.15-.748.35-.35.566-.683.748-1.15.137-.353.3-.882.344-1.857.048-1.055.058-1.37.058-4.041v-.08c0-2.597-.01-2.917-.058-3.96-.045-.976-.207-1.505-.344-1.858a3.097 3.097 0 00-.748-1.15 3.098 3.098 0 00-1.15-.748c-.353-.137-.882-.3-1.857-.344-1.023-.047-1.351-.058-3.807-.058zM12 6.865a5.135 5.135 0 110 10.27 5.135 5.135 0 010-10.27zm0 1.802a3.333 3.333 0 100 6.666 3.333 3.333 0 000-6.666zm5.338-3.205a1.2 1.2 0 110 2.4 1.2 1.2 0 010-2.4z" clip-rule="evenodd" />
                                </svg>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pt-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-amber-300/70">
                <p>&copy; {{ date('Y') }} HARIDWAR BLISS FOOD & BEVERAGES PVT. LTD. (CIN: U11040UT2025PTC019429).
                    Pure Haridwar Gangajal (Packaged). All rights reserved.</p>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                    <a href="{{ route('terms') }}" class="hover:text-white transition">Terms & Conditions</a>
                    <a href="{{ route('privacy') }}" class="hover:text-white transition">Privacy Policy</a>
                    <a href="{{ route('cancellation-policy') }}" class="hover:text-white transition">Cancellation Policy</a>
                    <a href="{{ route('payment-delivery-policy') }}" class="hover:text-white transition">Payment &amp; Delivery Policy</a>
                    <a href="{{ route('faqs') }}" class="hover:text-white transition">FAQs</a>
                    <div class="flex items-center gap-3 sm:pl-3 sm:border-l sm:border-amber-800/80">
                        <a href="https://www.facebook.com/profile.php?id=61596766471785" target="_blank" rel="noopener noreferrer"
                            class="text-amber-300 hover:text-white transition hover:scale-110" aria-label="Follow Blu Bliss on Facebook" title="Facebook">
                            <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z" clip-rule="evenodd" /></svg>
                        </a>
                        <a href="https://www.instagram.com/bluebliss_gangajal/" target="_blank" rel="noopener noreferrer"
                            class="text-amber-300 hover:text-white transition hover:scale-110" aria-label="Follow Blu Bliss on Instagram" title="Instagram">
                            <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" d="M12.315 2c2.43 0 2.784.013 3.808.06 1.064.049 1.791.218 2.427.465a4.902 4.902 0 011.772 1.153 4.902 4.902 0 011.153 1.772c.247.636.416 1.363.465 2.427.048 1.067.06 1.407.06 4.123v.08c0 2.643-.012 2.987-.06 4.043-.049 1.064-.218 1.791-.465 2.427a4.902 4.902 0 01-1.153 1.772 4.902 4.902 0 01-1.772 1.153c-.636.247-1.363.416-2.427.465-1.067.048-1.407.06-4.123.06h-.08c-2.643 0-2.987-.012-4.043-.06-1.064-.049-1.791-.218-2.427-.465a4.902 4.902 0 01-1.772-1.153 4.902 4.902 0 01-1.153-1.772c-.247-.636-.416-1.363-.465-2.427-.047-1.024-.06-1.379-.06-3.808v-.63c0-2.43.013-2.784.06-3.808.049-1.064.218-1.791.465-2.427a4.902 4.902 0 011.153-1.772A4.902 4.902 0 015.45 2.525c.636-.247 1.363-.416 2.427-.465C8.901 2.013 9.256 2 11.685 2h.63zm-.081 1.802h-.468c-2.456 0-2.784.011-3.807.058-.975.045-1.504.207-1.857.344-.467.182-.8.398-1.15.748-.35.35-.566.683-.748 1.15-.137.353-.3.882-.344 1.857-.047 1.023-.058 1.351-.058 3.807v.468c0 2.456.011 2.784.058 3.807.045.975.207 1.504.344 1.857.182.466.399.8.748 1.15.35.35.683.566 1.15.748.353.137.882.3 1.857.344 1.054.048 1.37.058 4.041.058h.08c2.597 0 2.917-.01 3.96-.058.976-.045 1.505-.207 1.858-.344.466-.182.8-.398 1.15-.748.35-.35.566-.683.748-1.15.137-.353.3-.882.344-1.857.048-1.055.058-1.37.058-4.041v-.08c0-2.597-.01-2.917-.058-3.96-.045-.976-.207-1.505-.344-1.858a3.097 3.097 0 00-.748-1.15 3.098 3.098 0 00-1.15-.748c-.353-.137-.882-.3-1.857-.344-1.023-.047-1.351-.058-3.807-.058zM12 6.865a5.135 5.135 0 110 10.27 5.135 5.135 0 010-10.27zm0 1.802a3.333 3.333 0 100 6.666 3.333 3.333 0 000-6.666zm5.338-3.205a1.2 1.2 0 110 2.4 1.2 1.2 0 010-2.4z" clip-rule="evenodd" /></svg>
                        </a>
                    </div>
                </div>
                <a href="https://www.rapiddigitalgrowth.com/" target="_blank" rel="noopener noreferrer"
                    class="text-amber-300 hover:text-white transition hover:scale-110 text-xs font-mono">Website by Rapid Digital Growth</a>
            </div>
        </div>
    </footer>

    <!-- Slide-over Ajax Cart Drawer -->
    <x-cart-drawer />

    <!-- Privacy Cookie Consent Banner (when enabled) -->
    <x-cookie-consent-banner />
</body>

</html>