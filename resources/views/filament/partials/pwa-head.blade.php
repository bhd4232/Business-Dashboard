<link rel="manifest" href="{{ $manifestUrl }}">
<meta name="theme-color" content="{{ $themeColor }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $shortName }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
@if ($iconUrl)
    <link rel="apple-touch-icon" href="{{ $iconUrl }}">
@endif
