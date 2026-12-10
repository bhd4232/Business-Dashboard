@php
    use App\Support\ImsNumbers;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->relation ?: __('Nominee') }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ ImsNumbers::percent($record->share_percent) }}</span>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ $record->phone ?: '—' }}</span>
        @if ($record->nid)
            <span>{{ __('NID / passport number') }} {{ $record->nid }}</span>
        @endif
    </div>
</div>
