{{-- Orders list on a phone: what was ordered, one line per item with its photo and how many pieces (owner request 2026-11-07). --}}
<span class="zz-ol-items">
    @foreach ($lines as $line)
        <span class="zz-ol-item">
            <span class="zz-ol-item-img">
                @if ($line['image'])
                    <img src="{{ $line['image'] }}" alt="" loading="lazy" decoding="async">
                @endif
            </span>
            <span class="zz-ol-item-name">{{ $line['name'] }}</span>
            <span class="zz-ol-item-qty">× {{ $line['quantity'] }}</span>
        </span>
    @endforeach
    @if ($more > 0)
        <span class="zz-ol-item-more">{{ __('+:count more', ['count' => $more]) }}</span>
    @endif
</span>
