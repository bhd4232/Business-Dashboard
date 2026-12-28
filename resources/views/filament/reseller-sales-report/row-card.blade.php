@php
    use App\Filament\Resources\Resellers\ResellerResource;
    use App\Support\MoneyFormatter;

    $row = $record;
@endphp

<div class="zz-rsr-card">
    <div class="zz-rsr-card-top">
        <div class="zz-rsr-card-identity">
            <a href="{{ ResellerResource::getUrl('view', ['record' => $row['id']]) }}">{{ $row['name'] }}</a>
            <span>{{ number_format((int) $row['orders']) }} {{ __('Orders') }}@if ((int) $row['cancelled'] > 0 || (int) $row['returned'] > 0) · {{ number_format((int) $row['cancelled']) }} {{ __('Cancelled') }} · {{ number_format((int) $row['returned']) }} {{ __('Returned') }}@endif</span>
        </div>
        <span class="zz-rsr-card-profit">{{ MoneyFormatter::currency((float) $row['profit']) }}</span>
    </div>

    <div class="zz-rsr-card-metrics">
        <div><span>{{ __('Sales') }}</span><b>{{ MoneyFormatter::currency((float) $row['sales']) }}</b></div>
        <div><span>{{ __('Reseller profit') }}</span><b>{{ MoneyFormatter::currency((float) $row['profit']) }}</b></div>
    </div>

    <div class="zz-rsr-card-meta">
        <span>{{ __('Payable') }} {{ MoneyFormatter::currency((float) $row['payable']) }}</span>
        <span>{{ __('Paid out') }} {{ MoneyFormatter::currency((float) $row['paid_out']) }}</span>
        @if ((float) $row['team_share'] > 0)
            <span>{{ __("Leader's share") }} {{ MoneyFormatter::currency((float) $row['team_share']) }}</span>
        @endif
        @if ((float) $row['pending'] > 0)
            <span>{{ __('Pending delivery') }} {{ MoneyFormatter::currency((float) $row['pending']) }}</span>
        @endif
    </div>
</div>
