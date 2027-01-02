<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\SupplierAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Warehouse → Purchasing → Suppliers → one supplier (ERP audit A6 + A9, owner rule 2027-01-02: each thing in its
 * own place). The supplier's account exactly as the web's Supplier Account report shows it
 * (SupplierAccountService::statement(), SupplierStatement::lines()), the goods receipts (GRN) the account reads
 * from, and the payments made to the supplier. Read only; the same permission as the Suppliers list.
 */
class OfficeSupplierAccountController extends Controller
{
    public const PRODUCT_LIMIT = 50;

    public const RECEIPT_LIMIT = 20;

    public const PAYMENT_LIMIT = 20;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected SupplierAccountService $accounts,
    ) {}

    /** GET office/warehouse/suppliers/{company}/{supplier} */
    public function show(Request $request, int $company, int $supplier): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.view')) {
            return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
        }

        $open = $this->staffAccess->companiesFor($user)->first(fn (Company $c): bool => (int) $c->getKey() === $company);
        $notFound = response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);

        if (! $open) {
            return $notFound;
        }

        return $this->context->within($open, function () use ($open, $supplier, $notFound): JsonResponse {
            $row = Supplier::query()->find($supplier);

            if (! $row) {
                return $notFound;
            }

            $statement = $this->accounts->statement($row);
            $lines = $statement->lines();
            $products = collect($statement->products)->sortByDesc('value_received')->values();

            $receipts = PurchaseReceipt::query()
                ->where('supplier_id', $row->getKey())
                ->withCount('items')
                ->with('items')
                ->latest('received_on')
                ->latest('id')
                ->limit(self::RECEIPT_LIMIT)
                ->get();

            $payments = SupplierPayment::query()
                ->where('supplier_id', $row->getKey())
                ->latest('payment_date')
                ->latest('id')
                ->limit(self::PAYMENT_LIMIT)
                ->get();

            return response()->json([
                'ok' => true,
                'company_id' => (int) $open->getKey(),
                'company_name' => (string) $open->name,
                'currency' => strtoupper((string) ($open->currency ?: 'BDT')),
                'as_of' => $statement->asOf->toDateString(),
                'supplier' => [
                    'id' => (int) $row->getKey(),
                    'name' => (string) $row->name,
                    'company_label' => $row->company_name,
                    'phone' => $row->phone,
                ],
                // What we still owe him (the account's last line) and why the figure may not be final.
                'balance' => $this->decimal($statement->balance()),
                'balance_note' => (string) (end($lines)['note'] ?? ''),
                'is_final' => $statement->isFinal(),
                'lines' => array_map(fn (array $l): array => ['label' => $l['label'], 'value' => $this->decimal($l['value']), 'strong' => (bool) $l['strong']], $lines),
                'products' => $products->take(self::PRODUCT_LIMIT)->map(fn (array $p): array => [
                    'name' => (string) $p['product'],
                    'received' => (int) $p['received'],
                    'short' => (int) $p['short'],
                    'damage' => (int) $p['damage'],
                    'sold' => (int) $p['sold'],
                    'outside' => (int) $p['outside'],
                    'taken' => (int) $p['taken'],
                    'stock' => (int) $p['stock'],
                    'value' => $this->decimal($p['value_received']),
                    'difference' => (int) $p['difference'],
                ])->all(),
                'more_products' => max(0, $products->count() - self::PRODUCT_LIMIT),
                // Goods receipts (GRN): the deliveries the account is worked out from.
                'receipts' => $receipts->map(fn (PurchaseReceipt $r): array => [
                    'id' => (int) $r->getKey(),
                    'number' => (string) $r->receipt_number,
                    'date' => $r->received_on?->toDateString(),
                    'reference' => $r->reference,
                    'lines' => (int) $r->items_count,
                    'pieces' => (int) $r->items->sum('quantity'),
                    'short' => (int) $r->items->sum('short_quantity'),
                    'damage' => (int) $r->items->sum('damage_quantity'),
                    'value' => $this->decimal($r->items->sum(fn (PurchaseReceiptItem $i): float => $i->value())),
                    'opening' => (bool) $r->is_opening,
                ])->all(),
                'receipts_total' => PurchaseReceipt::query()->where('supplier_id', $row->getKey())->count(),
                'payments' => $payments->map(fn (SupplierPayment $p): array => [
                    'id' => (int) $p->getKey(),
                    'number' => (string) $p->payment_number,
                    'date' => $p->payment_date?->toDateString(),
                    'amount' => $this->decimal($p->amount ?? 0),
                    'method' => __(SupplierPayment::METHODS[$p->method] ?? ucfirst((string) $p->method)),
                    'reference' => $p->reference,
                ])->all(),
            ]);
        });
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
