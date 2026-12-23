<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Title, description, canonical, robots, hreflang, Open Graph, X/Twitter and
             the JSON-LD. All of it is declared in App\Providers\HeadServiceProvider —
             site-wide in defaults(), per page in the view composer that fires just
             before this layout renders. --}}
        @head
        <style>
            [x-cloak] { display: none !important; }
        </style>
        {{-- Vendor assets by absolute path: a relative one only resolves when the working
             directory is public/, which is true for a web request and false for anything
             run through artisan — so the stylesheet would not compile under test. --}}
        @minifyStylesheet(['minireset.css', base_path('vendor/nickdekruijk/leap/resources/css/consent.css'), 'template.scss', 'project.scss'])

        {{--
            Matomo, when leap.consent.matomo is configured. requireCookieConsent means it
            measures every visitor but sets no cookie, so the cookie law is never
            triggered and the people who refuse are still counted; consent.js switches
            its cookies on once the analytics category is granted.

            Anything that cannot run cookieless — GA4, Meta, Hotjar — belongs in the
            "scripts_<category>" setting below, not here.

            Both the script and the tracking requests go to "js/", not matomo.js and
            matomo.php: js/index.php serves either, it ships with Matomo, and adblockers
            filter paths with "matomo" in them far more often.
        --}}
        @if (config('leap.consent.matomo.url') && config('leap.consent.matomo.site_id'))
            <script>
                var _paq = window._paq = window._paq || [];
                _paq.push(['requireCookieConsent']);
                _paq.push(['enableHeartBeatTimer']);
                @if ($siteSearch ?? null)
                    {{-- The first page of search results: a site search rather than a page
                         view, the way Matomo counts one --}}
                    _paq.push(['trackSiteSearch', @json($siteSearch['term']), false, @json($siteSearch['count'])]);
                @else
                    _paq.push(['trackPageView']);
                @endif
                _paq.push(['enableLinkTracking']);
                (function () {
                    var u = @json(rtrim(config('leap.consent.matomo.url'), '/') . '/');
                    _paq.push(['setTrackerUrl', u + 'js/']);
                    _paq.push(['setSiteId', @json((string) config('leap.consent.matomo.site_id'))]);
                    var d = document, g = d.createElement('script'), s = d.getElementsByTagName('script')[0];
                    g.async = true; g.src = u + 'js/'; s.parentNode.insertBefore(g, s);
                })();

                // Consent only turns Matomo's cookies on or off — it keeps measuring
                // either way. The hook lives here rather than in consent.js, so that
                // stays free of any knowledge of a particular vendor.
                document.addEventListener('consent:change', function (e) {
                    _paq.push([e.detail.analytics ? 'rememberCookieConsentGiven' : 'forgetCookieConsentGiven']);
                });

                // A page that changes its address without loading (the tag filter in
                // scripts.js, a panel or modal with pushState) sends a "page:view"
                // event, which counts as the page view it is to the visitor. GA4 sees
                // these history changes by itself, so this is for Matomo only.
                document.addEventListener('page:view', function (e) {
                    _paq.push(['setReferrerUrl', e.detail.referrer]);
                    _paq.push(['setCustomUrl', e.detail.url]);
                    _paq.push(['setDocumentTitle', e.detail.title]);
                    _paq.push(['trackPageView']);
                    _paq.push(['enableLinkTracking']);
                });

                // The live search (app/Livewire/Search.php) reports each term as it is
                // typed. Only the one someone stops at counts, not every prefix on the
                // way to it: a term is sent once the field has been still for a moment,
                // or when the visitor leaves the page for one of the results.
                (function () {
                    var pending = null, last = null, timer = null;

                    function flush() {
                        clearTimeout(timer);
                        if (pending && pending.term.length >= 2 && pending.term !== last) {
                            _paq.push(['trackSiteSearch', pending.term, false, pending.results]);
                            last = pending.term;
                        }
                        pending = null;
                    }

                    window.addEventListener('site-search', function (e) {
                        clearTimeout(timer);
                        pending = e.detail;
                        timer = setTimeout(flush, 1500);
                    });

                    window.addEventListener('pagehide', flush);
                })();

                document.addEventListener('DOMContentLoaded', function () {
                    if (window.consent && window.consent.has('analytics')) {
                        _paq.push(['rememberCookieConsentGiven']);
                    }
                });
            </script>
        @endif

        {{-- Code that needs NO consent. Trackers belong in scripts_<category>, below. --}}
        @if (function_exists('setting') && setting('html_head'))
            {!! setting('html_head') !!}
        @endif
    </head>

    <body x-data="navigation()" :class="{ 'nav-expanded': navExpanded, 'search-open': searchOpen }">
        <a href="#main" role="button" class="skip-link">@lang('Skip to content')</a>

        <nav class="nav" role="navigation" aria-label="@lang('Main menu')" :class="{ 'scrolling': scrolling }">
            <div class="nav-container main-width">
                {{-- The homepage of the language being read: the prefix is empty for the default locale --}}
                <a class="nav-logo" href="{{ \NickDeKruijk\Leap\Leap::localePrefix() ?: '/' }}" aria-label="@lang('To the homepage')">
                    <strong>{{ config('app.name') }}</strong>
                </a>
                <button class="nav-toggle" :aria-expanded="navExpanded.toString()" aria-controls="nav-main" x-on:click="navExpanded = !navExpanded" aria-label="@lang('Open or close the menu')">
                    <span></span><span></span><span></span>
                </button>
                @if (empty($hideNavigation))
                    <div class="nav-main-container">
                        <ul id="nav-main">
                            @foreach (App\Http\Controllers\PageController::getMenu() as $item)
                                @php $children = App\Http\Controllers\PageController::getMenu($item['id'] ?? 0); @endphp
                                {{-- Submenus fold open on desktop; inside the hamburger panel they are just listed under their parent --}}
                                <li @if ($children) x-data="{ subOpen: false }" x-on:mouseover="!isMobile && (subOpen = true)" x-on:mouseleave="subOpen = false" x-on:click.outside="subOpen = false" @endif>
                                    <a href="{{ $item['url'] }}" aria-current="{{ url($item['url']) == url()->current() ? 'page' : 'false' }}">{{ $item['title'] }}</a>
                                    @if ($children)
                                        <button type="button" class="nav-submenu-caret" x-show="!isMobile" :aria-expanded="subOpen.toString()" aria-haspopup="true" aria-controls="submenu-{{ $item['id'] }}" x-on:click="subOpen = !subOpen" x-on:mouseover="subOpen = true" aria-label="{{ __('Open or close the :name submenu', ['name' => $item['title']]) }}"></button>
                                        <ul id="submenu-{{ $item['id'] }}" x-cloak x-show="subOpen || isMobile" x-transition>
                                            @foreach ($children as $child)
                                                <li><a href="{{ $child['url'] }}" aria-current="{{ url($child['url']) == url()->current() ? 'page' : 'false' }}">{{ $child['title'] }}</a></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                            @php $localeUrls ??= App\Http\Controllers\PageController::localeUrls($page ?? null); @endphp
                            @if (count($localeUrls) > 1)
                                <li class="nav-locale-switch">
                                    @foreach ($localeUrls as $code => $l)
                                        <a href="{{ $l['url'] }}" @class(['active' => $l['active']]) aria-current="{{ $l['active'] ? 'true' : 'false' }}">{{ strtoupper($code) }}</a>
                                    @endforeach
                                </li>
                            @endif
                            <li class="nav-search-item">
                                <button class="nav-search-button" x-on:click="searchOpen = !searchOpen" :aria-expanded="searchOpen.toString()" aria-controls="search-overlay" aria-label="@lang('Search')">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" width="20" height="20">
                                        <circle cx="11" cy="11" r="8" />
                                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                                    </svg>
                                </button>
                            </li>
                        </ul>
                    </div>
                @endif
            </div>
        </nav>

        <div id="search-overlay" class="search-overlay" x-cloak x-show="searchOpen" x-transition.opacity.duration.200ms x-on:click.self="searchOpen = false" role="dialog" aria-modal="true" aria-label="@lang('Search')">
            <livewire:search />
        </div>

        {{-- Above the content, below the bar: an item page passes the overview it hangs
             under as $parent, a plain page has none, and an error page neither. --}}
        <x-breadcrumbs :page="$page ?? null" :parent="$parent ?? null" />

        @yield('content')

        <footer class="footer">
            @php
                // The frontend template suggests nickdekruijk/settings; degrade gracefully when it is absent
                $hasSettings = function_exists('setting');
                $footerContact = $hasSettings ? setting('footer_contact') : null;
                $socials = $hasSettings ? array_filter(setting_array('socials') ?: []) : [];
                $footerCopyright = $hasSettings ? setting('footer_copyright') : null;
                $footerLinks = $hasSettings ? setting_array('footer_links') ?: [] : [];

                // An empty line in footer_links starts a new row
                $footerRows = [[]];
                foreach ($footerLinks as $label => $url) {
                    if ($url) {
                        $footerRows[array_key_last($footerRows)][$label] = $url;
                    } elseif (is_int($label)) {
                        $footerRows[] = [];
                    }
                }
                $footerRows = array_filter($footerRows);
            @endphp
            <div class="main-width">
                <strong class="footer-name">{{ config('app.name') }}</strong>
                <div class="footer-columns">
                    @if ($footerContact)
                        {{-- A line "label:https://..." becomes a link that opens beside this site, and an e-mail address a mailto link --}}
                        <div>{!! nl2br(preg_replace([
                            '~^(.+?)[ \t]*:[ \t]*(https?://\S+)[ \t\r]*$~mi',
                            '~<a .*?</a>(*SKIP)(*F)|[\w.+-]+@[\w-]+\.[\w.-]+~',
                        ], [
                            '<a href="$2" target="_blank" rel="noopener">$1</a>',
                            '<a href="mailto:$0">$0</a>',
                        ], e($footerContact))) !!}</div>
                    @endif
                    <div>
                        <strong>@lang('Go straight to')</strong>
                        <ul>
                            @foreach (App\Http\Controllers\PageController::getMenu() as $item)
                                <li><a href="{{ $item['url'] }}">{{ $item['title'] }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                    @if ($socials)
                        <div>
                            <strong>@lang('Social media')</strong>
                            <ul class="footer-socials">
                                @foreach ($socials as $name => $url)
                                    <li>
                                        <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($name) }}">
                                            <x-dynamic-component :component="'fab-' . \Illuminate\Support\Str::slug($name)" class="social-icon" aria-hidden="true" />
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                @if ($footerCopyright || $footerRows)
                    <div class="footer-columns footer-fine">
                        <div>{!! nl2br(e($footerCopyright)) !!}</div>
                        @if ($footerRows)
                            <div class="footer-rows">
                                @foreach ($footerRows as $footerRow)
                                    <ul class="footer-links">
                                        @foreach ($footerRow as $label => $url)
                                            {{-- A line without a colon has a number for a label and is plain text. Another site opens beside this one. --}}
                                            @if (is_int($label) && ! preg_match('~^(https?:|/|#)~i', $url))
                                                <li>{{ $url }}</li>
                                            @else
                                                <li><a href="{{ $url }}"{!! preg_match('~^https?://~i', $url) ? ' target="_blank" rel="noopener"' : '' !!}>{{ $label }}</a></li>
                                            @endif
                                        @endforeach
                                    </ul>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </footer>

        {{--
            Consent-gated scripts, one slot per optional category. An editor pastes the
            vendor's own snippet into the "scripts_analytics" (or _marketing, …) setting;
            it sits in a <template>, which the browser parses but never runs — no script
            executes, no request goes out, not even for an external src. consent.js clones
            it into the page only once that category is granted.

            This is why the template needs to know nothing about GA4, Meta or Hotjar: any
            vendor snippet works, unchanged.
        --}}
        @foreach (NickDeKruijk\Leap\Classes\Consent::optionalCategories() as $consentCategory => $consentDetails)
            @if (function_exists('setting') && setting('scripts_'.$consentCategory))
                <template data-consent="{{ $consentCategory }}">{!! setting('scripts_'.$consentCategory) !!}</template>
            @endif
        @endforeach

        @include('leap::consent-banner')

        @minifyJavascript([
            base_path('vendor/nickdekruijk/leap/resources/js/consent.js'),
            base_path('vendor/nickdekruijk/vanilla-slider/slider.js'),
            base_path('vendor/nickdekruijk/horizontal-scroller/horizontal-scroller.js'),
            'scripts.js',
        ])
        @livewireScripts
    </body>

</html>
