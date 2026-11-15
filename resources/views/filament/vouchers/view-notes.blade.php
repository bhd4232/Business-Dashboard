@php
    $d = \App\Filament\Resources\Vouchers\Support\VoucherViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-vd-card">
    <h3 class="zz-vd-h">
        <x-filament::icon icon="heroicon-o-pencil-square" class="zz-vd-hi" />
        {{ __('Notes') }}
    </h3>
    @if ($d['purpose'] !== '')
        <p class="zz-vd-note">{{ $d['purpose'] }}</p>
    @endif
    @if ($d['remarks'] !== '' && $d['remarks'] !== $d['purpose'])
        <p class="zz-vd-note zz-vd-note-muted">{{ $d['remarks'] }}</p>
    @endif
    @if ($d['purpose'] === '' && $d['remarks'] === '')
        <p class="zz-vd-empty">{{ __('No notes.') }}</p>
    @endif
</div>
