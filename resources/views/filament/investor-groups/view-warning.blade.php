@php
    use App\Filament\Resources\InvestorGroups\InvestorGroupResource;

    $group = $getLivewire()->getRecord();
    $note = InvestorGroupResource::cycleNote($group);
@endphp

@if ($note)
    <div class="zz-pv">
        <section class="zz-pd-card zz-project-warning">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="zz-pd-hi" />
                {{ __('Cycle needs attention') }}
            </h3>
            <p class="zz-project-warning-text">{{ $note }}</p>
        </section>
    </div>
@endif
