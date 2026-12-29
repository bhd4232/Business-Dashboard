@php
    use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
    use App\Models\InvestorGroup;
    use App\Support\MoneyFormatter;

    $tone = match ($record->status) {
        InvestorGroup::STATUS_RUNNING => 'ok',
        InvestorGroup::STATUS_OPEN => 'info',
        default => 'plain',
    };
@endphp

<div class="zz-group-card">
    <div class="zz-group-card-top">
        <div class="zz-group-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->group_code }} · {{ __(':count months per project', ['count' => \App\Support\BanglaDigits::numberFormat($record->cycle_months)]) }}</span>
        </div>
        <span class="zz-group-card-status zz-group-card-status-{{ $tone }}">{{ InvestorGroupResource::statusLabel($record->status) }}</span>
    </div>

    <div class="zz-group-card-meta">
        <span class="zz-group-card-chip">{{ __('Members') }} {{ \App\Support\BanglaDigits::numberFormat($record->active_members_count) }}</span>
        <span class="zz-group-card-chip">{{ __('Projects') }} {{ \App\Support\BanglaDigits::numberFormat($record->projects_count) }}</span>
        <span class="zz-group-card-chip">{{ MoneyFormatter::screenCurrency((float) ($record->active_deposits_sum ?? 0), 'BDT') }} {{ __('deposits') }}</span>
    </div>

    @if ($record->running_since)
        <div class="zz-group-card-date">{{ __('Running since') }} {{ $record->running_since->localFormat('d M Y') }}</div>
    @endif
</div>
