@php
    use App\Support\CompanyMedia;
    use Illuminate\Support\Str;

    $product = $record;
    $imageUrl = CompanyMedia::filamentPublicUrl($product->image, $product);
    $initials = Str::upper(
        collect(explode(' ', trim((string) $product->name)))
            ->filter(fn (string $part): bool => preg_match('/[\p{L}\p{N}]/u', $part) === 1)
            ->map(fn (string $part): string => Str::substr(preg_replace('/[^\p{L}\p{N}]+/u', '', $part) ?: $part, 0, 1))
            ->take(2)
            ->implode(''),
    );
@endphp

<div @class(['zz-product-list-thumb', 'is-empty' => ! $imageUrl])>
    @if ($imageUrl)
        <img
            src="{{ $imageUrl }}"
            alt="{{ $product->name }}"
            loading="lazy"
            decoding="async"
            onerror="this.style.display='none'; this.parentElement.classList.add('is-empty');"
        >
    @endif
    <span class="zz-product-list-thumb-initial" aria-hidden="true">{{ $initials ?: '—' }}</span>
</div>
