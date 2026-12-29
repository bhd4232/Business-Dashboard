@php
    use App\Models\Investor;
    use App\Support\ImsNumbers;
    use App\Support\InvestorIdentity;

    $investor = $getLivewire()->getRecord();
    $canManage = auth()->user()?->hasPermission('investments.manage') ?? false;
    $isCompany = $investor->isCompany();
    $nominees = $investor->nomineeList();
    $jointInvestments = $investor->jointInvestments()->active()->with(['project:id,project_code,name', 'investor:id,name'])->get();
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon :icon="$isCompany ? 'heroicon-o-building-office-2' : 'heroicon-o-identification'" class="zz-pd-hi" />
            {{ $isCompany ? __('Company details') : __('Investor details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Investor type') }}</dt><dd>{{ Investor::typeLabel($investor->investor_type) }}</dd></div>
            @if ($isCompany)
                <div><dt>{{ __('Trade licence number') }}</dt><dd>{{ $investor->trade_licence_number ?: '—' }}</dd></div>
                <div><dt>{{ __('TIN number') }}</dt><dd>{{ $investor->tin_number ?: '—' }}</dd></div>
            @else
                <div><dt>{{ __('Guardian') }}</dt><dd>{{ $investor->guardian_name ?: '—' }}</dd></div>
                <div><dt>{{ __('Date of birth') }}</dt><dd>{{ $investor->date_of_birth?->localFormat('d M Y') ?: '—' }}</dd></div>
            @endif
            <div><dt>{{ __('Phone') }}</dt><dd>{{ $investor->phone ?: '—' }}</dd></div>
            <div><dt>{{ __('WhatsApp number') }}</dt><dd>{{ $investor->whatsapp_number ?: '—' }}</dd></div>
            <div><dt>{{ __('Email') }}</dt><dd>{{ $investor->email ?: '—' }}</dd></div>
            @unless ($isCompany)
                <div><dt>{{ __('NID / Passport') }}</dt><dd>{{ InvestorIdentity::normalize($investor->nid_number) ?? '—' }}</dd></div>
            @endunless
            <div><dt>{{ __('Channel Partner') }}</dt><dd>{{ $investor->channelPartner?->name ?: __('Direct') }}</dd></div>
            <div><dt>{{ __('Address') }}</dt><dd>{{ $investor->address ?: '—' }}</dd></div>
        </dl>
    </section>

    @if ($isCompany)
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-user" class="zz-pd-hi" />
                {{ __('Authorised representative') }}
            </h3>
            <dl class="zz-pd-kv">
                <div><dt>{{ __('Name') }}</dt><dd>{{ $investor->representative_name ?: '—' }}</dd></div>
                <div><dt>{{ __('Designation') }}</dt><dd>{{ $investor->representative_designation ?: '—' }}</dd></div>
                <div><dt>{{ __('NID / Passport') }}</dt><dd>{{ $investor->representative_nid ?: '—' }}</dd></div>
                <div><dt>{{ __('Phone') }}</dt><dd>{{ $investor->representative_phone ?: '—' }}</dd></div>
            </dl>
        </section>
    @else
        {{-- Every nominee, one block each; with more than one, the share of each is shown. --}}
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-users" class="zz-pd-hi" />
                {{ $nominees->count() > 1 ? __('Nominees') : __('Nominee') }}
            </h3>
            @forelse ($nominees as $nominee)
                <dl class="zz-pd-kv" @if (! $loop->first) style="margin-top: 0.75rem; padding-top: 0.75rem; border-top: 1px solid rgba(128, 128, 128, 0.25);" @endif>
                    <div><dt>{{ __('Name') }}</dt><dd>{{ $nominee['name'] }}</dd></div>
                    <div><dt>{{ __('Relation') }}</dt><dd>{{ $nominee['relation'] ?: '—' }}</dd></div>
                    <div><dt>{{ __('Phone') }}</dt><dd>{{ $nominee['phone'] ?: '—' }}</dd></div>
                    <div><dt>{{ __('NID / Passport') }}</dt><dd>{{ $nominee['nid'] ?: '—' }}</dd></div>
                    <div><dt>{{ __('Address') }}</dt><dd>{{ $nominee['address'] ?: '—' }}</dd></div>
                    @if ($nominee['share'] !== null)
                        <div><dt>{{ __('Share') }}</dt><dd>{{ ImsNumbers::percent($nominee['share']) }}</dd></div>
                    @endif
                </dl>
            @empty
                <p class="zz-pd-empty">{{ __('No nominee recorded.') }}</p>
            @endforelse
        </section>
    @endif

    @if ($jointInvestments->isNotEmpty())
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-user-plus" class="zz-pd-hi" />
                {{ __('Joint investments') }}
            </h3>
            <dl class="zz-pd-kv">
                @foreach ($jointInvestments as $joint)
                    <div>
                        <dt>{{ $joint->project?->project_code ?: $joint->project?->name }}</dt>
                        <dd>{{ __('Main investor') }}: {{ $joint->investor?->name }} · {{ \App\Support\MoneyFormatter::screenCurrency((float) $joint->amount, 'BDT') }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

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
