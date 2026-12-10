@php
    use App\Models\StockMovement;

    $movement = $getLivewire()->getRecord();
    $damageSource = $movement->damage_source ? (StockMovement::damageSources()[$movement->damage_source] ?? $movement->damage_source) : '—';
@endphp

<div class="zz-pv">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Movement details') }}
        </h3>
        <dl class="zz-pd-kv zz-movement-kv">
            <div><dt>{{ __('Reason') }}</dt><dd>{{ $movement->reason ?: __('No reason') }}</dd></div>
            <div><dt>{{ __('Damage source') }}</dt><dd>{{ $damageSource }}</dd></div>
            <div><dt>{{ __('Reference type') }}</dt><dd>{{ $movement->reference_type ?: __('No reference') }}</dd></div>
            <div><dt>{{ __('Reference ID') }}</dt><dd>{{ $movement->reference_id ?: '—' }}</dd></div>
            <div class="zz-movement-full"><dt>{{ __('Note') }}</dt><dd>{{ $movement->note ?: __('No note') }}</dd></div>
        </dl>
    </section>
</div>
