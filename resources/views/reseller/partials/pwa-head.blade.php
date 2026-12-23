{{--
    The tags that make the reseller portal installable as an app (owner request 2026-12-17): the manifest, the colour
    of the phone's bar and the iPhone's own "Add to Home Screen" tags. Used by the portal's pages and the landing page.
    Needs $company (the portal's company, or null).
--}}
<link rel="manifest" href="{{ route('filament.reseller.pwa.manifest', [], false) }}">
<meta name="theme-color" content="{{ \App\Support\ResellerPwa::themeColor($company) }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\ResellerPwa::shortName($company) }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" sizes="180x180" href="{{ route('filament.reseller.pwa.icon', ['variant' => \App\Support\ResellerPwa::TOUCH_ICON], false) }}">
