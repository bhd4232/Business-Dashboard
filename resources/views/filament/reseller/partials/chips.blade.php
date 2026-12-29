{{-- A row of filter chips with counts (one tap filters the list). $chips: key => [label, count, tone (optional: danger)]; $active: key; $method: Livewire method; $nullKey: key sent as null; $label, $attr, $itemAttr. --}}
<div class="rp-chips" role="tablist" aria-label="{{ $label }}" {{ $attr }}>
    @foreach ($chips as $key => $chip)
        <button
            type="button"
            role="tab"
            wire:click="{{ $method }}({{ $key === ($nullKey ?? null) ? 'null' : "'".$key."'" }})"
            aria-selected="{{ $active === $key ? 'true' : 'false' }}"
            {{ $itemAttr }}="{{ $key }}"
            @class(['rp-chip', 'rp-chip-danger' => ($chip['tone'] ?? null) === 'danger'])
        >{{ $chip['label'] }} <b>{{ \App\Support\BanglaDigits::number($chip['count']) }}</b></button>
    @endforeach
</div>
