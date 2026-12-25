@php
    // The store owner's own tracking (Meta Pixel, Google Analytics 4, TikTok), inside their store only. The reseller
    // comes from the storefront_reseller request attribute (set only inside a reseller store), so another reseller's
    // IDs can never appear here, and the main store shows none of this. Where the company asks visitors for tracking
    // consent, these wait for it too, like the company Pixel.
    $resellerPixels = isset($previewSlug)
        ? ['meta' => null, 'ga4' => null, 'tiktok' => null]
        : \App\Support\ResellerPixels::forRequest($setting, request());
    // A reseller who typed the company's own pixel id must not have it started twice.
    $metaTracking = app(\App\Services\StorefrontMetaTrackingService::class);
    $resellerMetaPixel = $metaTracking->browserEnabled($setting, request()) && in_array($resellerPixels['meta'], $metaTracking->browserPixelIds($setting), true)
        ? null
        : $resellerPixels['meta'];
@endphp

@if ($resellerPixels['ga4'])
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $resellerPixels['ga4'] }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', {{ Illuminate\Support\Js::from($resellerPixels['ga4']) }});
    </script>
@endif

@if ($resellerMetaPixel)
    <script>
        !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
        n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
        n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
        t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}
        (window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
        fbq('init', {{ Illuminate\Support\Js::from($resellerMetaPixel) }});
        fbq('trackSingle', {{ Illuminate\Support\Js::from($resellerMetaPixel) }}, 'PageView');
    </script>
    <noscript><img height="1" width="1" class="hidden" alt="" src="https://www.facebook.com/tr?id={{ $resellerMetaPixel }}&amp;ev=PageView&amp;noscript=1"></noscript>
@endif

@if ($resellerPixels['tiktok'])
    <script>
        !function (w, d, t) {
            w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];
            ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};
            for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);
            ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};
            ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;ttq._o=ttq._o||{};ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript";o.async=!0;o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};
            ttq.load({{ Illuminate\Support\Js::from($resellerPixels['tiktok']) }});
            ttq.page();
        }(window, document, 'ttq');
    </script>
@endif
