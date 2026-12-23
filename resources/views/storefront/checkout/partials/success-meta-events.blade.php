{{-- Purchase for checkout.success (Meta, and in a reseller's store also their GA4 / TikTok), shared by every theme. Needs $setting and $order. --}}
@push('meta-events')
    @php
        $metaTracking = app(\App\Services\StorefrontMetaTrackingService::class);
    @endphp
    @php
        $companyPurchase = ! isset($previewSlug) && $metaTracking->shouldFireBrowserPurchase($setting, $order, request());
        $resellerPixels = isset($previewSlug) ? ['meta' => null, 'ga4' => null, 'tiktok' => null] : \App\Support\ResellerPixels::forRequest($setting, request());
        $resellerSale = ['value' => (float) $order->total_amount, 'currency' => $order->company?->currency ?: 'BDT'];
    @endphp
    @if (array_filter($resellerPixels))
        <script>
            @if ($resellerPixels['meta'] && ! $companyPurchase)
                fbq('trackSingle', {{ Illuminate\Support\Js::from($resellerPixels['meta']) }}, 'Purchase', {{ Illuminate\Support\Js::from($resellerSale) }}, {eventID: {{ Illuminate\Support\Js::from('reseller-'.$order->order_number) }}});
            @endif
            @if ($resellerPixels['ga4'])
                gtag('event', 'purchase', {{ Illuminate\Support\Js::from(['transaction_id' => $order->order_number] + $resellerSale) }});
            @endif
            @if ($resellerPixels['tiktok'])
                ttq.track('CompletePayment', {{ Illuminate\Support\Js::from($resellerSale) }}, {event_id: {{ Illuminate\Support\Js::from('reseller-'.$order->order_number) }}});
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
