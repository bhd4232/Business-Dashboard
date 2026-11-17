@php
    use App\Models\Lead;
    $lead = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-lead-media">
        <x-filament::icon icon="heroicon-o-user-plus" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __(Lead::SOURCES[$lead->source] ?? $lead->source) }} · {{ $lead->assignedUser?->name ?: __('Unassigned') }}</p>
        <h2>{{ $lead->name }}</h2>
        <p class="zz-pd-sub">{{ $lead->phone ?: '—' }}@if ($lead->email) · {{ $lead->email }} @endif</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ in_array($lead->status, ['won'], true) ? 'ok' : (in_array($lead->status, ['lost'], true) ? 'bad' : 'warn') }}">{{ __(Lead::STATUSES[$lead->status] ?? $lead->status) }}</span>
            <span class="zz-pd-chip">{{ ucfirst($lead->temperature) }}</span>
            @if ($lead->converted_customer_id)
                <span class="zz-pd-chip zz-pd-chip-ok">{{ __('Converted') }}</span>
            @endif
        </div>
    </div>
</div>
