<?php

namespace App\Filament\Resources\Vouchers\Support;

use App\Models\CustomerPayment;
use App\Models\Voucher;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;

/**
 * Read-only values for the voucher page (ViewVoucher).
 *
 * The voucher page draws the voucher's existing values, approval trail and
 * attachments; no workflow, money or permission rule is changed here.
 */
class VoucherViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Voucher $voucher): array
    {
        $voucher->loadMissing([
            'account',
            'customer',
            'supplier',
            'order',
            'orders',
            'purchase',
            'expenseCategory',
            'fundSource',
            'submitter',
            'verifier',
            'approver',
            'attachments',
        ]);

        $status = $voucher->status ?: Voucher::STATUS_PENDING;
        $type = $voucher->type ?: Voucher::TYPE_CREDIT;

        return [
            'number' => $voucher->voucher_number ?: '—',
            'type' => __(Voucher::TYPES[$type] ?? ucfirst((string) $type)),
            'typeTone' => $type === Voucher::TYPE_CREDIT ? 'ok' : 'info',
            'status' => __(Voucher::STATUSES[$status] ?? ucfirst((string) $status)),
            'statusTone' => match ($status) {
                Voucher::STATUS_APPROVED => 'ok',
                Voucher::STATUS_VERIFIED => 'info',
                Voucher::STATUS_REJECTED, Voucher::STATUS_CANCELLED => 'bad',
                default => 'warn',
            },
            'amount' => MoneyFormatter::screenCurrency((float) $voucher->amount, $voucher->currency ?: 'BDT'),
            'transaction' => $voucher->transaction_type
                ? __(Voucher::TRANSACTION_TYPES[$voucher->transaction_type] ?? $voucher->transaction_type)
                : '—',
            'account' => $voucher->account?->name ?: '—',
            'customer' => $voucher->customer?->name,
            'supplier' => $voucher->supplier?->name,
            'purchase' => $voucher->purchase?->purchase_number,
            'expenseCategory' => $voucher->expenseCategory?->name,
            'fundSource' => $voucher->fundSource?->name,
            'orders' => $voucher->orders->pluck('order_number')->filter()->values()->all(),
            'paymentMethod' => $voucher->payment_method ? __(CustomerPayment::METHODS[$voucher->payment_method] ?? ucfirst((string) $voucher->payment_method)) : null,
            'confirmation' => $voucher->confirmation_source
                ? __(Voucher::CONFIRMATION_SOURCES[$voucher->confirmation_source] ?? $voucher->confirmation_source)
                : null,
            'transactionId' => $voucher->transaction_id,
            'date' => ($voucher->created_at ? LocalTime::dateTime($voucher->created_at) : null),
            'submitter' => $voucher->submitter?->name,
            'verifier' => $voucher->verifier?->name,
            'verifierAt' => ($voucher->verified_at ? LocalTime::dateTime($voucher->verified_at) : null),
            'approver' => $voucher->approver?->name,
            'approverAt' => ($voucher->approved_at ? LocalTime::dateTime($voucher->approved_at) : null),
            'rejectionReason' => $voucher->rejection_reason,
            'purpose' => trim((string) $voucher->purpose),
            'remarks' => trim((string) $voucher->remarks),
            'result' => self::resultLabel($voucher),
            'attachments' => $voucher->attachments
                ->map(fn ($attachment): array => [
                    'label' => $attachment->label ?: basename((string) $attachment->file_path),
                    'type' => $attachment->file_type,
                    'url' => route('voucher-attachments.download', ['attachment' => $attachment->getKey()]),
                ])
                ->values()
                ->all(),
        ];
    }

    private static function resultLabel(Voucher $voucher): ?string
    {
        $model = $voucher->resultingModel();

        if (! $model) {
            return null;
        }

        return class_basename($model).' #'.$model->getKey();
    }
}
