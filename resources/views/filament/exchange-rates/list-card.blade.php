@php
    use App\Models\ExchangeRate;
@endphp

<div class="zz-rate-card">
    <div class="zz-rate-card-top">
        <div class="zz-rate-card-identity">
            <b>{{ ExchangeRate::labelFor($record->currency) }}</b>
            <span>{{ $record->rate_date?->localFormat('d M Y') ?: '—' }}</span>
        </div>
        <span class="zz-rate-card-chip">{{ $record->currency }}</span>
    </div>

    <div class="zz-rate-card-value">
        <b>{{ \App\Support\BanglaDigits::localize(rtrim(rtrim(number_format((float) $record->rate, 6), '0'), '.')) }}</b>
        <span>{{ __('Rate (BDT for 1 unit)') }}</span>
    </div>

    @if (filled($record->note))
        <p class="zz-rate-card-note">{{ $record->note }}</p>
    @endif

    @if ($record->trashed() && $record->deleted_at)
        <p class="zz-rate-card-note">{{ __('Moved to trash at') }} {{ $record->deleted_at->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</p>
    @endif
</div>
