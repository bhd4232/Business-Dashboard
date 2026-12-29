@php
    use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
    use App\Support\MoneyFormatter;

    $investment = $record;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $investment->project?->name ?: __('Investment') }}</b>
            <span>{{ $investment->project?->project_code ?: '—' }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ InvestmentRecordResource::statusLabel($investment->status) }}</span>
    </div>
    <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) $investment->amount, 'BDT') }}</div>
    <div class="zz-pr-card-meta">
        <span>{{ $investment->invested_at?->localFormat('d M Y') ?: '—' }}</span>
        @if ($investment->withdrawn_at)
            <span>{{ __('Withdrawn on') }} {{ $investment->withdrawn_at->localFormat('d M Y') }}</span>
        @endif
    </div>
</div>
