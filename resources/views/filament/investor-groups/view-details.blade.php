@php
    use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;

    $group = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-user-group" class="zz-pd-hi" />
            {{ __('Group details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Group code') }}</dt><dd>{{ $group->group_code }}</dd></div>
            <div><dt>{{ __('Opened on') }}</dt><dd>{{ $group->opened_on?->localFormat('d M Y') ?: '—' }}</dd></div>
            <div><dt>{{ __('Running since') }}</dt><dd>{{ $group->running_since?->localFormat('d M Y') ?: '—' }}</dd></div>
            @if ($group->isClosed())
                <div><dt>{{ __('Closed on') }}</dt><dd>{{ $group->closed_on?->localFormat('d M Y') ?: '—' }}</dd></div>
                <div><dt>{{ __('Closed because') }}</dt><dd>{{ $group->close_reason ?: '—' }}</dd></div>
            @endif
            <div><dt>{{ __('Months per project') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($group->cycle_months) }}</dd></div>
            <div><dt>{{ __('Automatic cycles') }}</dt><dd>{{ $group->auto_cycle ? __('On') : __('Off') }}</dd></div>
            <div><dt>{{ __('Current project') }}</dt><dd>
                @if ($group->currentProject)
                    <a href="{{ InvestmentProjectResource::getUrl('view', ['record' => $group->currentProject]) }}">{{ $group->currentProject->project_code }}</a>
                @else
                    —
                @endif
            </dd></div>
        </dl>
        <h3 class="zz-pd-h zz-group-note-heading">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Notes') }}
        </h3>
        @if ($group->notes)
            <p class="zz-pv-notetext">{{ $group->notes }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No notes.') }}</p>
        @endif
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-banknotes" class="zz-pd-hi" />
            {{ __('Money') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Active deposits') }}</dt><dd>{{ \App\Support\MoneyFormatter::screenCurrency($group->totalActiveDeposits(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Profit split') }}</dt><dd>{{ \App\Support\MoneyFormatter::screenNumber($group->investor_share_percent) }}% / {{ \App\Support\MoneyFormatter::screenNumber($group->channel_partner_share_percent) }}% / {{ \App\Support\MoneyFormatter::screenNumber($group->company_share_percent) }}%</dd></div>
            <div><dt>{{ __('Receiving fund source') }}</dt><dd>{{ $group->receivingFundSource?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Payout fund source') }}</dt><dd>{{ $group->payoutFundSource?->name ?: '—' }}</dd></div>
        </dl>
    </section>
</div>
