@php
    use App\Models\AgreementTemplate;

    $published = $record->isPublished();
@endphp

<div class="zz-agreement-card">
    <div class="zz-agreement-card-top">
        <div class="zz-agreement-card-identity">
            <b>{{ $record->title }}</b>
            <span>{{ AgreementTemplate::kindLabel($record->kind) }} · {{ __('Version') }} {{ \App\Support\BanglaDigits::number($record->version) }}</span>
        </div>
        <span class="zz-agreement-card-status zz-agreement-card-status-{{ $published ? 'ok' : 'warn' }}">{{ $published ? __('Published') : __('Draft') }}</span>
    </div>

    <div class="zz-agreement-card-meta">
        <span class="zz-agreement-card-chip">{{ __('Accepted by') }} {{ \App\Support\BanglaDigits::numberFormat((int) $record->acceptances_count) }}</span>
        @if ($record->published_at)
            <span class="zz-agreement-card-date">{{ \App\Support\LocalTime::date($record->published_at) }}</span>
        @endif
    </div>

    @if ($record->trashed() && $record->deleted_at)
        <p class="zz-agreement-card-note">{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($record->deleted_at) }}</p>
    @endif
</div>
