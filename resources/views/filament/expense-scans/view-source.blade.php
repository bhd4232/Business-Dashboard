@php
    $scan = $getLivewire()->getRecord();
@endphp

<div class="zz-pv">
    <section class="zz-pd-card zz-scan-source">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-photo" class="zz-pd-hi" />
            {{ __('Source (photo / pasted text)') }}
        </h3>
        @include('filament.expense-scans.images', ['scan' => $scan])
    </section>
</div>
