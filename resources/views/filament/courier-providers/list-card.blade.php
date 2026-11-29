@php
    use App\Models\CourierProvider;
    use Illuminate\Support\Str;

    $provider = $record;
    $partner = __(CourierProvider::DRIVERS[$provider->driver] ?? Str::headline((string) $provider->driver));
@endphp

<div class="zz-provider-card">
    <div class="zz-provider-card-top">
        <div class="zz-provider-card-identity">
            <b>{{ $provider->name }}</b>
            <span>{{ $partner }}</span>
        </div>
        <span class="zz-provider-card-status {{ $provider->is_active ? 'zz-provider-card-status-ok' : '' }}">{{ $provider->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    <div class="zz-provider-card-party">
        <span>{{ $provider->settings['contact_person'] ?? '—' }}</span>
        @if (filled($provider->settings['phone'] ?? null))
            <span>· {{ $provider->settings['phone'] }}</span>
        @endif
    </div>

    <div class="zz-provider-card-meta">
        @if (filled($provider->settings['warehouse'] ?? null))
            <span class="zz-provider-card-chip">{{ $provider->settings['warehouse'] }}</span>
        @endif
        @if ($provider->is_default)
            <span class="zz-provider-card-chip">{{ __('Default courier') }}</span>
        @endif
        @if (($provider->sync_failure_count ?? 0) > 0)
            <span class="zz-provider-card-chip is-bad">{{ __(':count failures', ['count' => $provider->sync_failure_count]) }}</span>
        @endif
    </div>
</div>
