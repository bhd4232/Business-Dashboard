@php
    use App\Models\CourierWebhookLog;

    $log = $record;
    $status = match ($log->status) {
        'processed' => __('Processed'),
        'failed', 'rejected' => __('Failed'),
        'ignored' => __('Ignored'),
        default => __('Pending'),
    };
    $tone = match ($log->status) {
        'processed' => 'ok',
        'failed', 'rejected' => 'bad',
        'ignored' => 'plain',
        default => 'warn',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $log->event ?: __('Event') }}</b>
            <span>{{ $log->provider?->name ?: __('No provider') }} · {{ $log->created_at?->localFormat('d M Y, H:i') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        <span class="zz-cl-chip">{{ $log->delivery_id ?: __('No event ID') }}</span>
        <span>{{ __('Attempts') }} {{ (int) $log->attempts }}</span>
    </div>

    @if (filled($log->error))
        <p class="zz-cl-note">{{ $log->error }}</p>
    @endif

    @if ($log->processed_at)
        <div class="zz-cl-meta">
            <span>{{ __('Processed') }} {{ $log->processed_at->localFormat('d M Y, H:i') }}</span>
        </div>
    @endif
</div>
