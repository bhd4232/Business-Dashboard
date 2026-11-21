<?php

namespace App\Services;

use App\Models\ResellerPayoutRequest;
use App\Models\Voucher;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\URL;

/**
 * Sharing a debit voucher (owner request 2026-11-20): staff send "this payment is needed" to whoever pays. The link
 * is a signed URL that opens a PDF without logging in, and it works only while the voucher still waits to be paid:
 * once the voucher is approved (paid), rejected, cancelled or moved to Trash it shows that it is closed instead.
 * The account number is shown in full, because the person paying needs all of it.
 */
class VoucherShareService
{
    public const CLOSED_PAID = 'paid';

    public const CLOSED_REJECTED = 'rejected';

    public const CLOSED_CANCELLED = 'cancelled';

    public const CLOSED_REMOVED = 'removed';

    /** Every debit voucher that is still waiting to be paid. */
    public function isShareable(Voucher $voucher): bool
    {
        return $voucher->isDebit()
            && ! $voucher->trashed()
            && in_array($voucher->status, [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED], true);
    }

    /** Why a link no longer works: paid, rejected, cancelled or removed. */
    public function closedReason(Voucher $voucher): string
    {
        return match (true) {
            $voucher->trashed() => self::CLOSED_REMOVED,
            $voucher->status === Voucher::STATUS_APPROVED => self::CLOSED_PAID,
            $voucher->status === Voucher::STATUS_REJECTED => self::CLOSED_REJECTED,
            $voucher->status === Voucher::STATUS_CANCELLED => self::CLOSED_CANCELLED,
            default => self::CLOSED_REMOVED,
        };
    }

    /** The signed link; it carries the sharer's language so the PDF opens in it. */
    public function url(Voucher $voucher): string
    {
        return URL::signedRoute('vouchers.share', ['voucher' => $voucher->getKey(), 'lang' => app()->getLocale()]);
    }

    /**
     * Who the money goes to: for a reseller's withdrawal the reseller and the account they asked for (all of the
     * number); for any other voucher the supplier or customer it names.
     *
     * @return array{name: ?string, phone: ?string, method: ?string, account: ?string}
     */
    public function payTo(Voucher $voucher): array
    {
        $request = ResellerPayoutRequest::withoutGlobalScopes()->with('reseller')->where('voucher_id', $voucher->getKey())->first();

        if ($request) {
            return [
                'name' => $request->reseller?->business_name ?: $request->reseller?->name,
                'phone' => $request->reseller?->phone,
                'method' => __(ResellerPayoutRequest::METHODS[$request->method] ?? (string) $request->method),
                'account' => $request->account_details,
            ];
        }

        $party = $voucher->supplier ?? $voucher->customer;

        return [
            'name' => $party?->name,
            'phone' => $party?->phone,
            'method' => filled($voucher->payment_method) ? str((string) $voucher->payment_method)->headline()->toString() : null,
            'account' => null,
        ];
    }

    /** The text that goes with the link when it is shared. */
    public function message(Voucher $voucher, string $url): string
    {
        $to = $this->payTo($voucher);
        $currency = $voucher->company?->currency ?: 'BDT';
        $destination = collect([$to['method'], $to['account']])->filter()->implode(' ');
        $who = collect([$to['name'], $to['phone']])->filter()->implode(', ');

        return __('This voucher needs a payment: :voucher, :amount:to. Details: :link', [
            'voucher' => $voucher->voucher_number,
            'amount' => MoneyFormatter::currency((float) $voucher->amount, $currency),
            'to' => $destination !== '' || $who !== '' ? ' → '.trim($destination.($who !== '' ? ' ('.$who.')' : '')) : '',
            'link' => $url,
        ]);
    }
}
