@php
    use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
    use App\Models\InvestmentProject;
    use App\Support\MoneyFormatter;

    $project = $getLivewire()->getRecord();
    $target = (float) $project->target_amount;
    $invested = $project->totalInvested();
    $progress = $target > 0 ? round(($invested / $target) * 100, 1) : null;
    $tone = match ($project->status) {
        'open' => 'info',
        'running' => 'warn',
        'settled' => 'ok',
        default => 'plain',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-project-media">
        <x-filament::icon icon="heroicon-o-briefcase" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $project->project_code }}</p>
        <h2>{{ $project->name }}</h2>
        <p class="zz-pd-sub">{{ $project->deal_reference ?: __('Investment project') }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ __(InvestmentProject::STATUSES[$project->status] ?? $project->status) }}</span>
            @if ($progress !== null)
                <span class="zz-pd-chip">{{ __('Funding') }} {{ \App\Support\MoneyFormatter::screenNumber($progress) }}%</span>
            @endif
            @if ($project->isGrouped())
                <a class="zz-pd-chip" href="{{ InvestorGroupResource::getUrl('view', ['record' => $project->group_id]) }}">{{ $project->group->name }} · P{{ $project->sequence_in_group }}</a>
            @endif
            @if ($project->investmentWindowLabel())
                <span class="zz-pd-chip">{{ $project->investmentWindowLabel() }}</span>
            @endif
        </div>
    </div>
</div>
