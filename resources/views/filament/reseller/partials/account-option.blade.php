{{-- One saved account as the label of a radio card (Withdrawals' request sheet). --}}
@php
    use App\Models\ResellerPayoutRequest;
    use App\Support\PayoutAccountMask;
@endphp
<span class="rp-acct">
    @include('filament.reseller.partials.method-mark', ['method' => $account->method])
    <span class="rp-acct-body">
        <span class="rp-acct-name">{{ __(ResellerPayoutRequest::METHODS[$account->method] ?? $account->method) }}@if ($account->is_default) <x-filament::badge color="info" size="sm">{{ __('Default') }}</x-filament::badge>@endif</span>
        <span class="rp-acct-num">{{ PayoutAccountMask::mask($account->method, $account->account_details) }}</span>
    </span>
</span>
