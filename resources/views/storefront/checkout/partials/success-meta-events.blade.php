{{-- Purchase for checkout.success (Meta, and in a reseller's store also their GA4 / TikTok), shared by every theme. Needs $setting and $order. --}}
@push('meta-events')
    @php
        $metaTracking = app(\App\Services\StorefrontMetaTrackingService::class);
    @endphp
    @php
        // The order was already there: its purchase was counted the first time.
        $repeated = session()->has(\App\Support\StorefrontOrderSuccessPage::REPEATED);
        $companyPurchase = ! $repeated && ! isset($previewSlug) && $metaTracking->shouldFireBrowserPurchase($setting, $order, request());
        $resellerPixels = $repeated || isset($previewSlug) ? ['meta' => null, 'ga4' => null, 'tiktok' => null] : \App\Support\ResellerPixels::forRequest($setting, request());
        $resellerSale = array_filter($resellerPixels) ? \App\Support\ResellerPixels::purchase($order) : [];
    @endphp
    @if (array_filter($resellerPixels))
        <script>
            @if ($resellerPixels['meta'] && ! $companyPurchase)
                fbq('trackSingle', {{ Illuminate\Support\Js::from($resellerPixels['meta']) }}, 'Purchase', {{ Illuminate\Support\Js::from($metaTracking->purchasePayload($order)) }}, {eventID: {{ Illuminate\Support\Js::from('reseller-'.$order->order_number) }}});
            @endif
            @if ($resellerPixels['ga4'])
                gtag('event', 'purchase', {{ Illuminate\Support\Js::from($resellerSale['ga4']) }});
            @endif
            @if ($resellerPixels['tiktok'])
                ttq.track('Purchase', {{ Illuminate\Support\Js::from($resellerSale['tiktok']) }}, {event_id: {{ Illuminate\Support\Js::from('reseller-'.$order->order_number) }}});
            @endif
        </script>
    @endif
    @if ($companyPurchase)
        <script>
            fbq(
                'track',
                'Purchase',
                {{ Illuminate\Support\Js::from($metaTracking->purchasePayload($order)) }},
                {eventID: {{ Illuminate\Support\Js::from($metaTracking->purchaseEventId($order)) }}}
            );
        </script>
    @endif
@endpush
