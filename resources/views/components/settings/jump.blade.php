@props([
    'items' => [],
    'title' => __('On this page'),
])

<aside class="zz-set-rail" aria-label="{{ $title }}">
    <span class="zz-set-rail-title">{{ $title }}</span>

    @foreach ($items as $index => $item)
        <a href="{{ $item['href'] }}" class="zz-set-rail-link">
            <em>{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</em>
            <span>{{ $item['label'] }}</span>
        </a>
    @endforeach
</aside>
