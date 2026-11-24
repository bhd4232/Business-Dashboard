@php
    use Illuminate\Support\Str;

    $event = $record;
    $change = (int) $event->score_change;
    $tone = $change < 0 ? 'bad' : ($change > 0 ? 'ok' : 'plain');
    $changeLabel = $change > 0 ? '+'.$change : (string) $change;
    $metadata = collect(is_array($event->metadata) ? $event->metadata : [])
        ->take(3)
        ->map(fn ($value, $key): string => Str::headline((string) $key).': '.(is_scalar($value) ? (string) $value : json_encode($value)))
        ->implode(' · ');
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $event->customer?->name ?: __('Customer') }}</b>
            <span>{{ $event->order?->order_number ? __('Order').' '.$event->order->order_number : __('No order') }} · {{ $event->created_at?->format('d M Y, H:i') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $changeLabel }}</span>
    </div>

    <div class="zz-cl-line">
        <span>{{ __(Str::headline((string) $event->event_type)) }}</span>
    </div>

    @if (filled($metadata))
        <p class="zz-cl-note">{{ $metadata }}</p>
    @endif
</div>
