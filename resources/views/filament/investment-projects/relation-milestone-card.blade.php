@php
    use App\Support\ImsNumbers;

    $milestone = $record;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $milestone->title }}</b>
            <span>{{ __('Planned for') }} {{ ImsNumbers::date($milestone->due_on) }}</span>
        </div>
        <span class="zz-pr-card-chip {{ $milestone->isDone() ? 'is-ok' : '' }}">{{ $milestone->isDone() ? __('Done') : __('Pending') }}</span>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Done on') }} {{ ImsNumbers::date($milestone->done_on) }}</span>
    </div>
</div>
