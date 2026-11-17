@php
    use App\Models\Investor;
    use App\Support\InvestorIdentity;

    $investor = $getLivewire()->getRecord();
    $canManage = auth()->user()?->hasPermission('investments.manage') ?? false;
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-identification" class="zz-pd-hi" />
            {{ __('Investor details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Guardian') }}</dt><dd>{{ $investor->guardian_name ?: '—' }}</dd></div>
            <div><dt>{{ __('Date of birth') }}</dt><dd>{{ $investor->date_of_birth?->format('d M Y') ?: '—' }}</dd></div>
            <div><dt>{{ __('Phone') }}</dt><dd>{{ $investor->phone ?: '—' }}</dd></div>
            <div><dt>{{ __('Email') }}</dt><dd>{{ $investor->email ?: '—' }}</dd></div>
            <div><dt>{{ __('NID / Passport') }}</dt><dd>{{ InvestorIdentity::normalize($investor->nid_number) ?? '—' }}</dd></div>
            <div><dt>{{ __('Channel Partner') }}</dt><dd>{{ $investor->channelPartner?->name ?: __('Direct') }}</dd></div>
            <div><dt>{{ __('Address') }}</dt><dd>{{ $investor->address ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-users" class="zz-pd-hi" />
            {{ __('Nominee') }}
        </h3>
        @if ($investor->nominee_name)
            <dl class="zz-pd-kv">
                <div><dt>{{ __('Name') }}</dt><dd>{{ $investor->nominee_name }}</dd></div>
                <div><dt>{{ __('Relation') }}</dt><dd>{{ $investor->nominee_relation ?: '—' }}</dd></div>
                <div><dt>{{ __('Phone') }}</dt><dd>{{ $investor->nominee_phone ?: '—' }}</dd></div>
                <div><dt>{{ __('NID / Passport') }}</dt><dd>{{ $investor->nominee_nid_or_passport ?: '—' }}</dd></div>
                <div><dt>{{ __('Address') }}</dt><dd>{{ $investor->nominee_address ?: '—' }}</dd></div>
            </dl>
        @else
            <p class="zz-pd-empty">{{ __('No nominee recorded.') }}</p>
        @endif
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-shield-check" class="zz-pd-hi" />
            {{ __('Security Documents') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Stamp No.') }}</dt><dd>{{ $investor->stamp_number ?: '—' }}</dd></div>
            <div><dt>{{ __('Cheque No.') }}</dt><dd>{{ $investor->cheque_number ?: '—' }}</dd></div>
        </dl>
    </section>

    @if ($canManage)
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-document-check" class="zz-pd-hi" />
                {{ __('Paper copies') }}
            </h3>
            <ul class="zz-investor-checklist">
                @foreach ($investor->documentChecklist() as $label => $onFile)
                    <li class="{{ $onFile ? 'is-ok' : 'is-missing' }}">{{ $onFile ? '✓' : '✗' }} {{ $label }}{{ $onFile ? '' : ' — '.__('missing') }}</li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
