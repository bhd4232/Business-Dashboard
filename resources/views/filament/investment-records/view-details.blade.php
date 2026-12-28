@php
    use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
    use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
    use App\Filament\Resources\Investors\InvestorResource;
    use App\Models\Investment;
    use App\Models\Voucher;
    use App\Support\ImsPanelLinks;
    use App\Support\MoneyFormatter;

    $record = $getLivewire()->getRecord();
    $project = $record->project;
    $investor = $record->investor;
    $withdrawalVoucher = $record->withdrawalVoucher;
@endphp

<div class="zz-pv zz-ir-stack">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Investment details') }}
        </h3>
        <dl class="zz-pd-kv zz-ir-kv">
            <div>
                <dt>{{ __('Project') }}</dt>
                <dd>
                    @if ($project)
                        <a href="{{ InvestmentProjectResource::getUrl('view', ['record' => $project]) }}">{{ $project->project_code }}</a>
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ __('Investor') }}</dt>
                <dd>
                    @if ($investor)
                        <a href="{{ InvestorResource::getUrl('view', ['record' => $investor]) }}">{{ $investor->name }}</a>
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ __('Amount') }}</dt>
                <dd>{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</dd>
            </div>
            <div>
                <dt>{{ __('Payment method') }}</dt>
                <dd>{{ __(Investment::PAYMENT_METHODS[$record->payment_method] ?? $record->payment_method) }}</dd>
            </div>
            <div>
                <dt>{{ __('Payment reference') }}</dt>
                <dd>{{ $record->payment_reference ?: '—' }}</dd>
            </div>
            <div>
                <dt>{{ __('Invested at') }}</dt>
                <dd>{{ $record->invested_at?->localFormat('d M Y') ?: '—' }}</dd>
            </div>
            <div>
                <dt>{{ __('Status') }}</dt>
                <dd>{{ InvestmentRecordResource::statusLabel($record->status) }}</dd>
            </div>
        </dl>
    </section>

    @if ($record->isWithdrawn())
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-arrow-uturn-left" class="zz-pd-hi" />
                {{ __('Withdrawal') }}
            </h3>
            <dl class="zz-pd-kv zz-ir-kv">
                <div>
                    <dt>{{ __('Withdrawn on') }}</dt>
                    <dd>{{ $record->withdrawn_at?->localFormat('d M Y') ?: '—' }}</dd>
                </div>
                <div>
                    <dt>{{ __('Withdrawal voucher') }}</dt>
                    <dd>
                        @if ($withdrawalVoucher)
                            <a href="{{ ImsPanelLinks::voucher($record->withdrawal_voucher_id) }}">{{ $withdrawalVoucher->voucher_number }}</a>
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>{{ __('Voucher status') }}</dt>
                    <dd>{{ $withdrawalVoucher ? __(Voucher::STATUSES[$withdrawalVoucher->status] ?? $withdrawalVoucher->status) : '—' }}</dd>
                </div>
                <div class="zz-ir-full">
                    <dt>{{ __('Note') }}</dt>
                    <dd>{{ $record->withdrawal_note ?: '—' }}</dd>
                </div>
            </dl>
        </section>
    @endif
</div>
