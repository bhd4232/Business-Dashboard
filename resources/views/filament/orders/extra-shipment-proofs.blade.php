{{-- Photo / video proof of an extra shipment: thumbnails that open full size. Used by the admin and the reseller portal. --}}
<div style="display:flex;flex-wrap:wrap;gap:0.5rem">
    @forelse ($shipment->proofFiles() as $proof)
        @if ($proof['type'] === 'video')
            <video src="{{ $proof['url'] }}" controls preload="metadata" style="height:9rem;max-width:100%;border-radius:0.5rem;background:#000"></video>
        @else
            <a href="{{ $proof['url'] }}" target="_blank" rel="noopener" onclick="event.stopPropagation()">
                <img src="{{ $proof['url'] }}" alt="{{ __('Proof') }}" loading="lazy" style="height:9rem;max-width:100%;border-radius:0.5rem;object-fit:cover">
            </a>
        @endif
    @empty
        <span>{{ __('No proof') }}</span>
    @endforelse
</div>
