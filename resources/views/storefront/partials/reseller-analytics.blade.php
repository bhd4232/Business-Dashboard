@php
    // Phase 2: the store owner's own tracking, inside their store only.
    // The reseller comes from the storefront_reseller request attribute
    // (set only inside a reseller store), so another reseller's IDs can
    // never appear here, and the main store shows none of this.
    $trackingReseller = request()->attributes->get('storefront_reseller');
    $resellerGaId = $trackingReseller?->reseller_ga_measurement_id;
    $resellerGaId = is_string($resellerGaId) && preg_match('/^G-[A-Z0-9]{4,}$/i', trim($resellerGaId))
        ? strtoupper(trim($resellerGaId))
        : null;
    $resellerPixelId = $trackingReseller?->reseller_meta_pixel_id;
    $resellerPixelId = is_string($resellerPixelId) && preg_match('/^\d{5,20}$/', trim($resellerPixelId))
        ? trim($resellerPixelId)
        : null;
    // Respect the company's consent setting the same way the company
    // Pixel does; no consent setup means tracking may run.
    $trackingConsentRequired = (bool) ($setting->meta_consent_required ?? false);
@endphp

@if (! isset($previewSlug) && ! $trackingConsentRequired)
    @if ($resellerGaId)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $resellerGaId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', {{ Illuminate\Support\Js::from($resellerGaId) }});
        </script>
    @endif

    @if ($resellerPixelId)
        <script>
            !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
            n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
            n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
            t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}
            (window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', {{ Illuminate\Support\Js::from($resellerPixelId) }});
            fbq('trackSingle', {{ Illuminate\Support\Js::from($resellerPixelId) }}, 'PageView');
        </script>
        <noscript><img height="1" width="1" class="hidden" alt="" src="https://www.facebook.com/tr?id={{ $resellerPixelId }}&amp;ev=PageView&amp;noscript=1"></noscript>
    @endif
@endif
