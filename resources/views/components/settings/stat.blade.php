@props([
    'label',
    'value',
    'note' => null,
])

<div {{ $attributes->class(['zz-set-stat']) }}>
    <span class="zz-set-stat-label">{{ $label }}</span>
    <b class="zz-set-stat-value">{{ $value }}</b>
    @if (filled($note))
        <span class="zz-set-stat-note">{{ $note }}</span>
    @endif
</div>
