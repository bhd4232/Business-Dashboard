@php
    use App\Models\CustomerRiskProfile;
    use App\Models\CustomerRiskReview;
    use App\Support\Lang;

    $review = $record;
    $status = __(Lang::map(CustomerRiskReview::STATUSES)[$review->status] ?? str($review->status)->headline()->toString());
    $level = __(Lang::map(CustomerRiskProfile::LEVELS)[$review->risk_level] ?? str($review->risk_level)->headline()->toString());
    $statusTone = match ($review->status) {
        CustomerRiskReview::STATUS_APPROVED => 'ok',
        CustomerRiskReview::STATUS_REJECTED => 'bad',
        default => 'warn',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $review->customer?->name ?: __('Customer') }}</b>
            <span>{{ $review->order?->order_number ? __('Order').' '.$review->order->order_number : __('No order') }} · {{ $review->created_at?->localFormat('d M Y, H:i') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $statusTone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        <span>{{ __(Lang::map(CustomerRiskReview::TYPES)[$review->approval_type] ?? str($review->approval_type)->headline()->toString()) }}</span>
        <span class="zz-cl-chip">{{ $level }}</span>
        <span>{{ __('Score') }} {{ (int) $review->risk_score }}</span>
    </div>

    @if (filled($review->reason))
        <p class="zz-cl-note">{{ $review->reason }}</p>
    @endif

    <div class="zz-cl-meta">
        <span>{{ $review->reviewer?->name ? __('Reviewed by').' '.$review->reviewer->name : __('Requested by').' '.($review->requester?->name ?: __('System')) }}</span>
        @if ($review->reviewed_at)
            <span>{{ $review->reviewed_at->localFormat('d M Y, H:i') }}</span>
        @endif
    </div>
</div>
