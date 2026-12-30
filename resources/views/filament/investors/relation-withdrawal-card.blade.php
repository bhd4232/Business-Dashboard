@php
    use App\Support\ImsNumbers;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ __('Given') }} {{ ImsNumbers::date($record->notice_given_at) }}</b>
            <span>{{ __('Effective') }} {{ ImsNumbers::date($record->effective_at) }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ \App\Filament\Resources\Investors\RelationManagers\WithdrawalNoticesRelationManager::statusLabel($record->status) }}</span>
    </div>
    <div class="zz-pr-card-meta">
        @if ($record->project?->name)
            <span>{{ $record->project->name }}</span>
        @elseif ($record->group?->name)
            <span>{{ $record->group->name }}</span>
        @else
            <span>{{ __('General exit notice') }}</span>
        @endif
        @if ($record->reason)
            <span>{{ $record->reason }}</span>
        @endif
    </div>
</div>
