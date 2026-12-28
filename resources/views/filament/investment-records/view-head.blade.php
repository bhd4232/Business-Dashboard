@php
    use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
    use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
    use App\Support\MoneyFormatter;

    $record = $getLivewire()->getRecord();
    $project = $record->project;
    $investor = $record->investor;
    $tone = match ($record->status) {
        'pending' => 'warn',
        'withdrawn' => 'plain',
        default => 'ok',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-ir-media">
        <x-filament::icon icon="heroicon-o-banknotes" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $project?->project_code ?: __('Investment') }}</p>
        <h2>{{ $investor?->name ?: __('Investment') }}</h2>
        <p class="zz-pd-sub">
            @if ($project)
                <a href="{{ InvestmentProjectResource::getUrl('view', ['record' => $project]) }}">{{ $project->name }}</a>
            @else
                {{ __('Investment project') }}
            @endif
        </p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ InvestmentRecordResource::statusLabel($record->status) }}</span>
            <span class="zz-pd-chip">{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</span>
            @if ($record->invested_at)
                <span class="zz-pd-chip">{{ $record->invested_at->localFormat('d M Y') }}</span>
            @endif
        </div>
    </div>
</div>
