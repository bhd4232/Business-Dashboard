@php
    use App\Filament\Resources\Resellers\ResellerResource;
    use App\Support\MoneyFormatter;

    $row = $record;
@endphp

<div class="zz-rsr-card">
    <div class="zz-rsr-card-top">
        <div class="zz-rsr-card-identity">
            <a href="{{ ResellerResource::getUrl('view', ['record' => $row['id']]) }}">{{ $row['name'] }}</a>
            <span>{{ \App\Support\BanglaDigits::numberFormat((int) $row['orders']) }} {{ __('Orders') }}@if ((int) $row['cancelled'] > 0 || (int) $row['returned'] > 0) · {{ \App\Support\BanglaDigits::numberFormat((int) $row['cancelled']) }} {{ __('Cancelled') }} · {{ \App\Support\BanglaDigits::numberFormat((int) $row['returned']) }} {{ __('Returned') }}@endif</span>
        </div>
        <span class="zz-rsr-card-profit">{{ MoneyFormatter::screenCurrency((float) $row['profit']) }}</span>
    </div>

    <div class="zz-rsr-card-metrics">
        <div><span>{{ __('Sales') }}</span><b>{{ MoneyFormatter::screenCurrency((float) $row['sales']) }}</b></div>
        <div><span>{{ __('Reseller profit') }}</span><b>{{ MoneyFormatter::screenCurrency((float) $row['profit']) }}</b></div>
    </div>

    <div class="zz-rsr-card-meta">
        <span>{{ __('Payable') }} {{ MoneyFormatter::screenCurrency((float) $row['payable']) }}</span>
        <span>{{ __('Paid out') }} {{ MoneyFormatter::screenCurrency((float) $row['paid_out']) }}</span>
        @if ((float) $row['team_share'] > 0)
            <span>{{ __("Leader's share") }} {{ MoneyFormatter::screenCurrency((float) $row['team_share']) }}</span>
        @endif
        @if ((float) $row['pending'] > 0)
            <span>{{ __('Pending delivery') }} {{ MoneyFormatter::screenCurrency((float) $row['pending']) }}</span>
        @endif
    </div>
</div>
