@php
    use App\Support\LocalTime;
    use App\Support\BanglaDigits;
    use App\Models\Customer;
    use App\Support\MoneyFormatter;

    $reseller = $record;
    $status = Customer::RESELLER_STATUSES[$reseller->reseller_status] ?? ucfirst((string) $reseller->reseller_status);
    $tone = match ($reseller->reseller_status) {
        'approved' => 'ok',
        'pending' => 'warn',
        'rejected' => 'bad',
        default => 'plain',
    };
    $store = $reseller->resellerStoreUrl() ?: $reseller->reseller_slug;
    $orders = BanglaDigits::localize(trans_choice(':count order|:count orders', (int) ($reseller->reseller_orders_count ?? 0), ['count' => (int) ($reseller->reseller_orders_count ?? 0)]));
@endphp

<div class="zz-reseller-card">
    <div class="zz-reseller-card-top">
        <div class="zz-reseller-card-identity">
            <b>{{ $reseller->name }}</b>
            <span>{{ $reseller->business_name ?: __('Applicant') }} · {{ $reseller->created_at ? LocalTime::date($reseller->created_at) : '—' }}</span>
        </div>
        @if ($reseller->trashed())
            <span class="zz-reseller-card-status zz-reseller-card-status-bad">{{ __('Deleted') }}</span>
        @else
            <span class="zz-reseller-card-status zz-reseller-card-status-{{ $tone }}">{{ __($status) }}</span>
        @endif
    </div>

    <div class="zz-reseller-card-party">
        <span>{{ $reseller->phone ?: '—' }}</span>
        @if ($reseller->email)
            <span>· {{ $reseller->email }}</span>
        @endif
    </div>

    <div class="zz-reseller-card-meta">
        @if ($store)
            <span class="zz-reseller-card-chip">{{ $store }}</span>
        @endif
        <span class="zz-reseller-card-chip">{{ $reseller->resellerLevel?->name ?: __('No level') }}</span>
        @if ($reseller->hasLeaderRate())
            <span class="zz-reseller-card-chip">{{ $reseller->isBlockedLeader() ? __('Blocked leader') : __('Team leader') }} · {{ \App\Support\BanglaDigits::number((int) $reseller->team_members_count) }}</span>
        @endif
        @if ($reseller->relationLoaded('referrer') && $reseller->referrer)
            <span class="zz-reseller-card-chip">{{ __('In the team of') }}: {{ $reseller->referrer->name }}</span>
        @endif
        @if ($reseller->trashed() && $reseller->deleted_at)
            <span class="zz-reseller-card-chip">{{ __('Deleted') }}: {{ LocalTime::date($reseller->deleted_at) }}</span>
        @endif
    </div>

    <div class="zz-reseller-card-money">
        <b>{{ MoneyFormatter::screenCurrency((float) ($reseller->deposit_balance ?? 0), 'BDT') }}</b>
        <span>{{ __('Deposit') }} · {{ $orders }}</span>
    </div>
</div>
