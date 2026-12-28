@php
    use App\Models\ProductReview;
    use Illuminate\Support\Str;

    $review = $record;
    $status = __(ProductReview::STATUSES[$review->status] ?? (string) $review->status);
    $productName = $review->product?->name ?? __('Product');
    $comment = filled($review->comment) ? Str::limit((string) $review->comment, 180) : null;
@endphp

<div class="zz-review-card">
    <div class="zz-review-card-top">
        <div class="zz-review-card-score" aria-label="{{ __('Rating') }}: {{ \App\Support\BanglaDigits::localize($review->rating.'/5') }}">
            <b>{{ \App\Support\BanglaDigits::numberFormat($review->rating) }}</b>
            <span>★</span>
        </div>

        <div class="zz-review-card-identity">
            <b>{{ $productName }}</b>
            <span>{{ $review->customer_name ?: __('Customer') }}</span>
            @if ($review->order?->order_number)
                <span>{{ __('Order') }} #{{ $review->order->order_number }}</span>
            @endif
        </div>

        <span @class([
            'zz-review-card-status',
            'is-ok' => $review->status === ProductReview::STATUS_APPROVED,
            'is-bad' => $review->status === ProductReview::STATUS_REJECTED,
            'is-pending' => $review->status === ProductReview::STATUS_PENDING,
        ])>{{ $status }}</span>
    </div>

    @if ($comment)
        <p class="zz-review-card-comment">“{{ $comment }}”</p>
    @endif

    <div class="zz-review-card-meta">
        @if ($review->created_at)
            <span>{{ __('Submitted') }} {{ \App\Support\BanglaDigits::localize($review->created_at->diffForHumans()) }}</span>
        @endif
        @if ($review->trashed())
            <span>{{ __('Moved to trash at') }} {{ $review->deleted_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</span>
        @endif
    </div>
</div>
