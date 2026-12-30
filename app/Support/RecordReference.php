<?php

namespace App\Support;

use App\Models\CompanyApiKey;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\FundTransfer;
use App\Models\Order;
use App\Models\OrderExtraShipment;
use App\Models\OrderPayment;
use App\Models\OrderSample;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReceiptItem;
use App\Models\StockMovement;
use App\Models\SupplierOrderItem;
use App\Models\SupplierPayment;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The record a stock or money line came from, named for a person ("Order · MAIN-20261225-01"),
 * never a class name and a bare database number.
 */
final class RecordReference
{
    public static function label(?string $type, int|string|null $id): ?string
    {
        if (blank($type)) {
            return null;
        }

        [$name, $numberPath] = match ($type) {
            Order::class => [__('Order'), 'order_number'],
            OrderPayment::class => [__('Order payment'), 'order.order_number'],
            OrderExtraShipment::class => [__('Extra shipment'), 'order.order_number'],
            OrderSample::class => [__('Sample'), 'order.order_number'],
            Purchase::class => [__('Purchase'), 'purchase_number'],
            PurchaseReceiptItem::class => [__('Goods Receipt'), 'receipt.receipt_number'],
            SupplierOrderItem::class => [__('Supplier order'), 'order.order_number'],
            SupplierPayment::class => [__('Supplier payment'), 'payment_number'],
            CustomerPayment::class => [__('Customer payment'), 'payment_number'],
            Expense::class => [__('Expense'), 'expense_number'],
            Voucher::class => [__('Voucher'), 'voucher_number'],
            FundTransfer::class => [__('Fund Transfer'), 'transfer_number'],
            Product::class => [__('Product'), 'sku'],
            StockMovement::class => [__('Stock movement'), null],
            CompanyApiKey::class => [__('Website API'), null],
            'warehouse_transfer' => [__('Warehouse transfer'), null],
            default => [class_basename($type), null],
        };

        if (! $id) {
            return $name;
        }

        $number = $numberPath ? self::number($type, $id, $numberPath) : null;

        return $number ? "{$name} · {$number}" : "{$name} #{$id}";
    }

    private static function number(string $type, int|string $id, string $path): ?string
    {
        if (! is_subclass_of($type, Model::class)) {
            return null;
        }

        $query = $type::query();

        // A deleted record still names the lines it left behind.
        if (in_array(SoftDeletes::class, class_uses_recursive($type), true)) {
            $query->withTrashed();
        }

        $value = data_get($query->find($id), $path);

        return filled($value) ? (string) $value : null;
    }
}
