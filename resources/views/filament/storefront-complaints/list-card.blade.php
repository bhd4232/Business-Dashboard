@php
    use App\Models\StorefrontComplaint;

    $complaint = $record;
    $status = StorefrontComplaint::STATUSES[$complaint->status] ?? $complaint->status;
    $tone = match ($complaint->status) {
        StorefrontComplaint::STATUS_RESOLVED => 'ok',
        StorefrontComplaint::STATUS_REVIEWING => 'warn',
        StorefrontComplaint::STATUS_CLOSED => 'plain',
        default => 'bad',
    };
@endphp

<div class="zz-complaint-card">
    <div class="zz-complaint-card-top">
        <div class="zz-complaint-card-identity">
            <b>{{ $complaint->complaint_number }}</b>
            <span>{{ $complaint->created_at?->localFormat('d M Y') }} · {{ $complaint->order?->order_number ?: __('Not matched') }}</span>
        </div>
        <span class="zz-complaint-card-status zz-complaint-card-status-{{ $tone }}">{{ __($status) }}</span>
    </div>

    <div class="zz-complaint-card-party">
        <span>{{ $complaint->customer_name ?: __('Not provided') }}</span>
        @if ($complaint->phone)
            <span>· {{ $complaint->phone }}</span>
        @endif
    </div>

    <div class="zz-complaint-card-meta">
        <span class="zz-complaint-card-chip">{{ __(StorefrontComplaint::ISSUE_TYPES[$complaint->issue_type] ?? $complaint->issue_type) }}</span>
        <span class="zz-complaint-card-chip">{{ __('Telegram: :status', ['status' => match ($complaint->telegram_status) { 'sent' => __('Sent'), 'failed' => __('Failed'), 'disabled' => __('Off'), default => __('Pending') }]) }}</span>
    </div>

    @if ($complaint->details)
        <div class="zz-complaint-card-note">{{ $complaint->details }}</div>
    @endif
</div>
