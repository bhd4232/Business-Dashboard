@php
    use App\Filament\Resources\InvestmentProjects\Pages\ViewInvestmentProject;

    $project = $getLivewire()->getRecord();
@endphp

@if ($project->capitalBaseGap() !== null && $project->status !== 'settled')
    <div class="zz-pv">
        <section class="zz-pd-card zz-project-warning">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="zz-pd-hi" />
                {{ __('Capital base vs landed cost') }}
            </h3>
            <p class="zz-project-warning-text">{{ ViewInvestmentProject::capitalGapMessage($project) }}</p>
        </section>
    </div>
@endif
