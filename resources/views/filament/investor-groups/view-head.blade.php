@php
    use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
    use App\Models\InvestorGroup;

    $group = $getLivewire()->getRecord();
    $tone = match ($group->status) {
        InvestorGroup::STATUS_RUNNING => 'ok',
        InvestorGroup::STATUS_OPEN => 'info',
        default => 'plain',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-group-media">
        <x-filament::icon icon="heroicon-o-user-group" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $group->group_code }} · {{ __(':count months per project', ['count' => \App\Support\BanglaDigits::numberFormat($group->cycle_months)]) }}</p>
        <h2>{{ $group->name }}</h2>
        <p class="zz-pd-sub">{{ $group->currentProject?->name ?: __('No project started yet') }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ InvestorGroupResource::statusLabel($group->status) }}</span>
            @if ($group->auto_cycle)
                <span class="zz-pd-chip">{{ __('Automatic cycles') }}</span>
            @endif
            @if ($group->running_since)
                <span class="zz-pd-chip">{{ __('Running since') }} {{ $group->running_since->localFormat('d M Y') }}</span>
            @endif
        </div>
    </div>
</div>
