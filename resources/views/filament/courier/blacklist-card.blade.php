@php
    $blacklist = $record;
    $identity = $blacklist->phone ?: $blacklist->email ?: $blacklist->ip_address ?: str($blacklist->address ?? '')->limit(60)->toString();
    $secondary = collect([
        $blacklist->phone ? $blacklist->email : null,
        $blacklist->ip_address,
    ])->filter()->implode(' · ');
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $identity ?: __('No identifier') }}</b>
            <span>{{ $blacklist->company?->name ?: __('All Companies') }} · {{ $blacklist->created_at?->format('d M Y') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status {{ $blacklist->is_active ? 'is-ok' : 'is-bad' }}">{{ $blacklist->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    @if (filled($secondary))
        <div class="zz-cl-line">
            <span>{{ $secondary }}</span>
        </div>
    @endif

    @if (filled($blacklist->reason))
        <p class="zz-cl-note">{{ $blacklist->reason }}</p>
    @endif

    <div class="zz-cl-meta">
        <span>{{ __('Added By') }} {{ $blacklist->creator?->name ?: __('System') }}</span>
        @if (filled($blacklist->address) && $identity !== $blacklist->address)
            <span>{{ str($blacklist->address)->limit(70) }}</span>
        @endif
    </div>
</div>
