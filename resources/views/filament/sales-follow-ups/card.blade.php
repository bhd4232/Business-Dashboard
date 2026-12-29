@php
    use App\Filament\Pages\SalesFollowUps;
    use App\Services\Crm\SalesFollowUpService;

    $followUp = $record;
    $name = $followUp->conversation?->profileDisplayName() ?? '—';
    $reason = SalesFollowUpService::reasonText($followUp->reason);
@endphp

<div class="zz-sales-followup-card">
    <div class="zz-sales-followup-head">
        <div class="zz-sales-followup-identity">
            <b>{{ $name }}</b>
            <span>{{ collect([SalesFollowUps::offerText($followUp), SalesFollowUps::timeText($followUp)])->filter()->implode(' · ') }}</span>
        </div>
        @if ($getLivewire()->showsStatus())
            <span class="zz-sales-followup-status is-{{ $followUp->status }}">{{ SalesFollowUps::statusLabel((string) $followUp->status) }}</span>
        @endif
    </div>
    <div class="zz-sales-followup-meta">
        <span>{{ SalesFollowUps::progressText($followUp) }}</span>
    </div>
    @if (filled($reason))
        <p class="zz-sales-followup-reason">{{ \Illuminate\Support\Str::limit($reason, 150) }}</p>
    @endif
</div>
