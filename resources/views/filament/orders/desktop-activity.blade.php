{{-- Order page on a wide screen, under the payments / costs / history tabs: what happened to the order (owner request 2026-11-04). --}}
@php
    $feed = app(\App\Services\OrderActivityFeedService::class)->narrate($getLivewire()->getRecord());
@endphp

<div class="zz-od-card">
    <h3 class="zz-od-h">{{ __('Activity') }}</h3>
    @if ($feed->isEmpty())
        <p class="zz-od-note">{{ __('No activity recorded yet.') }}</p>
    @else
        @include('filament.orders.activity-timeline', ['feed' => $feed])
    @endif
</div>
