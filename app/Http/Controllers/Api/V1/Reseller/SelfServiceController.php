<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Filament\Reseller\Pages\PayoutAccounts;
use App\Filament\Reseller\Pages\Statement;
use App\Http\Controllers\Reseller\ResellerBalanceVoucherPdfController;
use App\Models\Customer;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerPayoutRequest;
use App\Services\CompanyContext;
use App\Services\ResellerBalanceStatementService;
use App\Services\ResellerProfileService;
use App\Support\LocalTime;
use App\Support\PayoutAccountMask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * The reseller's own account in the StorX panel: profile and password, saved payout accounts, vouchers and the
 * balance statement as a file. The same rules as the portal's Profile, Payout accounts, Vouchers and Statement
 * pages, through the code those pages use. Everything is looked up under the signed-in reseller, so another
 * reseller's account or voucher is "not found".
 */
class SelfServiceController extends ResellerApiController
{
    public function __construct(protected ResellerProfileService $profiles, protected CompanyContext $context) {}

    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profiles->show($this->reseller($request))]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'sms' => ['required', 'boolean'],
        ]);
        $reseller = $this->reseller($request);
        $this->profiles->update($reseller, $data);

        return response()->json(['data' => $this->profiles->show($reseller->fresh())]);
    }

    /** The login's own password, owner or staff. This device stays signed in; the others must sign in again. */
    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200', Password::default(), 'different:current_password'],
        ]);
        /** @var Customer $login */
        $login = $request->attributes->get('reseller_login');
        $this->profiles->changePassword($login, $data['current_password'], $data['password'], $request->attributes->get('storefront_customer_token')?->getKey());

        return response()->json(['ok' => true]);
    }

    public function payoutAccounts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reseller($request)->resellerPayoutAccounts()->orderByDesc('is_default')->orderBy('id')->get()
            ->map(fn (ResellerPayoutAccount $account): array => $this->account($account))->all()]);
    }

    public function addPayoutAccount(Request $request): JsonResponse
    {
        $data = $this->accountData($request);
        $account = PayoutAccounts::store($this->reseller($request), $data['method'], trim($data['account_details']), $data['label'] ?? null, (bool) ($data['is_default'] ?? false));

        return response()->json(['data' => $this->account($account)], 201);
    }

    public function changePayoutAccount(Request $request, int $account): JsonResponse
    {
        $data = $this->accountData($request);
        $data['account_details'] = trim($data['account_details']);

        return response()->json(['data' => $this->account(PayoutAccounts::change($this->ownAccount($request, $account), $data))]);
    }

    public function defaultPayoutAccount(Request $request, int $account): JsonResponse
    {
        $record = $this->ownAccount($request, $account);
        PayoutAccounts::makeDefault($record);

        return response()->json(['data' => $this->account($record->refresh())]);
    }

    /** A request already sent keeps its own copy of the number, so removing a saved account changes no request. */
    public function removePayoutAccount(Request $request, int $account): JsonResponse
    {
        $this->ownAccount($request, $account)->delete();

        return response()->json(['ok' => true]);
    }

    public function vouchers(Request $request): JsonResponse
    {
        $page = ResellerBalanceVoucher::query()->with('order:id,order_number')
            ->where('customer_id', $this->reseller($request)->getKey())
            ->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (ResellerBalanceVoucher $voucher): array => [
                'id' => (int) $voucher->getKey(),
                'number' => $voucher->voucher_number,
                'order' => $voucher->order?->order_number,
                'date' => $voucher->created_at?->toIso8601String(),
                'products' => (float) $voucher->product_amount,
                'delivery' => (float) $voucher->delivery_charge,
                'from_deposit' => (float) $voucher->from_deposit,
                'from_earnings' => (float) $voucher->from_earnings,
                'total' => $voucher->totalAmount(),
            ])->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function voucherPdf(Request $request, int $voucher): Response
    {
        $reseller = $this->reseller($request);
        $record = ResellerBalanceVoucher::query()->where('customer_id', $reseller->getKey())->findOrFail($voucher);

        return $this->file(ResellerBalanceVoucherPdfController::pdf($record, $reseller, $this->context->company()), 'application/pdf', 'voucher-'.$record->voucher_number.'.pdf');
    }

    /** The statement as the portal's Statement page downloads it, with the same filters. */
    public function statement(Request $request, ResellerBalanceStatementService $statements): Response
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(['csv', 'pdf'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d'],
            'part' => ['nullable', Rule::in([ResellerBalanceStatementService::PART_DEPOSIT, ResellerBalanceStatementService::PART_EARNINGS])],
        ]);
        $reseller = $this->reseller($request);
        $statement = $statements->build($reseller);
        $rows = $statements->filtered($statement, $data['from'] ?? null, $data['until'] ?? null, $data['part'] ?? null);
        $name = 'balance-statement-'.LocalTime::today().'.'.$data['format'];

        return $data['format'] === 'csv'
            ? $this->file(Statement::csv($rows), 'text/csv; charset=UTF-8', $name)
            : $this->file(Statement::pdf($reseller, $this->context->company(), $statement, $rows, $data['from'] ?? null, $data['until'] ?? null), 'application/pdf', $name);
    }

    /** @return array{method: string, account_details: string, label?: ?string, is_default?: bool} */
    protected function accountData(Request $request): array
    {
        return $request->validate([
            'method' => ['required', Rule::in(array_keys(ResellerPayoutRequest::METHODS))],
            'account_details' => ['required', 'string', 'max:500'],
            'label' => ['nullable', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
        ]);
    }

    protected function ownAccount(Request $request, int $id): ResellerPayoutAccount
    {
        return $this->reseller($request)->resellerPayoutAccounts()->findOrFail($id);
    }

    /** @return array<string, mixed> Numbers leave the ERP masked, as everywhere in this API. */
    protected function account(ResellerPayoutAccount $account): array
    {
        return [
            'id' => (int) $account->getKey(),
            'method' => $account->method,
            'number' => PayoutAccountMask::mask($account->method, $account->account_details),
            'label' => $account->label,
            'is_default' => (bool) $account->is_default,
        ];
    }

    protected function file(string $contents, string $type, string $name): Response
    {
        return response($contents, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
