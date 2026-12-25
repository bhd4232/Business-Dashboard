<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Many cash-on-delivery orders at once from a reseller's CSV file (audit item, 2026-12-23). Every row goes through the
 * same placement service as the Create order page, so prices, stock and the store's rules are the same. All or
 * nothing: one wrong row and no order is created. Rows with the same phone number make one order.
 */
class ResellerOrderImportService
{
    /** A safety limit for one upload, not a business rule. */
    public const MAX_ROWS = 100;

    public const COLUMNS = ['name', 'phone', 'address', 'sku', 'quantity', 'price', 'note'];

    public function __construct(
        protected ResellerOrderPlacementService $placement,
        protected StorefrontCheckoutPolicyService $policies,
    ) {}

    /** The empty file a reseller fills in: the column names only (no made-up example that could be imported). */
    public function template(): string
    {
        return "\xEF\xBB\xBF".implode(',', self::COLUMNS)."\n";
    }

    /**
     * @return int the number of orders created
     *
     * @throws ValidationException with one message per wrong row, under the key `file`
     */
    public function import(Customer $reseller, string $contents): int
    {
        $rows = $this->rows($contents);
        $once = 'reseller-order-import:'.$reseller->getKey().':'.hash('sha256', $contents);

        // Claimed before anything is made, in one step: of two clicks at once only one goes on.
        if (! Cache::add($once, true, now()->addMinutes(10))) {
            $this->fail([__('This file was just imported. Look at your orders before sending it again.')]);
        }

        try {
            return $this->create($reseller, $rows);
        } catch (\Throwable $exception) {
            // Nothing was imported, so the corrected (or the same) file may be sent again.
            Cache::forget($once);

            throw $exception;
        }
    }

    /** @param  array<int, array<string, string>>  $rows */
    protected function create(Customer $reseller, array $rows): int
    {
        [$orders, $errors] = $this->plan($reseller, $rows);

        if ($errors !== []) {
            $this->fail($errors);
        }

        DB::transaction(function () use ($reseller, $orders): void {
            foreach ($orders as $order) {
                try {
                    $this->placement->place($reseller, $order['buyer'], array_values($order['lines']));
                } catch (ValidationException $exception) {
                    // Placement checks each order again; one refusal takes the whole file back.
                    $this->fail(array_map(
                        fn (string $message): string => __('Row :row: :problem', ['row' => $order['row'], 'problem' => $message]),
                        collect($exception->errors())->flatten()->all(),
                    ));
                }
            }
        });

        return count($orders);
    }

    /** @return array<int, array<string, string>> the filled rows, keyed by their line number in the file */
    protected function rows(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? '';

        if (! mb_check_encoding($contents, 'UTF-8')) {
            $this->fail([__('Save the file as "CSV UTF-8" and upload it again.')]);
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $contents);
        rewind($handle);
        $header = array_map(fn ($name): string => strtolower(trim((string) $name)), fgetcsv($handle, escape: '') ?: []);

        if (array_diff(['name', 'phone', 'address', 'sku', 'quantity'], $header) !== []) {
            $this->fail([__('The first line must have the column names of the template.')]);
        }

        $rows = [];

        for ($line = 2; ($values = fgetcsv($handle, escape: '')) !== false; $line++) {
            $row = [];

            foreach (self::COLUMNS as $column) {
                $at = array_search($column, $header, true);
                $row[$column] = $at === false ? '' : trim((string) ($values[$at] ?? ''));
            }

            if (implode('', $row) !== '') {
                $rows[$line] = $row;
            }

            if (count($rows) > self::MAX_ROWS) {
                $this->fail([__('One file can hold :max rows at most.', ['max' => self::MAX_ROWS])]);
            }
        }

        fclose($handle);

        if ($rows === []) {
            $this->fail([__('The file has no rows.')]);
        }

        return $rows;
    }

    /**
     * Turns the rows into orders (one per phone number) and checks each one as the Create order page would.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array{0: array<string, array{row: int, buyer: array{name: string, phone: string, address: string, note: ?string}, lines: array<int, array<string, mixed>>}>, 1: list<string>}
     */
    protected function plan(Customer $reseller, array $rows): array
    {
        $products = [];

        foreach ($this->placement->catalog($reseller) as $product) {
            if (filled($product->sku)) {
                $products[mb_strtolower($product->sku)] = [$product->getKey(), null];
            }

            foreach ($product->activeVariants as $variant) {
                if (filled($variant->sku)) {
                    $products[mb_strtolower($variant->sku)] = [$product->getKey(), $variant->getKey()];
                }
            }
        }

        $orders = [];
        $errors = [];
        $problem = function (int $line, string $message) use (&$errors): void {
            $errors[] = __('Row :row: :problem', ['row' => $line, 'problem' => $message]);
        };

        foreach ($rows as $line => $row) {
            $phone = $this->policies->normalizeLocalPhone($row['phone']);
            $quantity = filter_var($row['quantity'], FILTER_VALIDATE_INT);
            $item = $products[mb_strtolower($row['sku'])] ?? null;
            $wrong = match (true) {
                $row['name'] === '' => __('The customer name is missing.'),
                $phone === null => __('The phone number is not an 11 digit mobile number.'),
                $row['address'] === '' => __('The delivery address is missing.'),
                $item === null => __('No product with this SKU is in your store.'),
                $quantity === false || $quantity < 1 => __('Enter a quantity of at least 1.'),
                $row['price'] !== '' && ! is_numeric($row['price']) => __('The price is not a number.'),
                isset($orders[$phone]) && $orders[$phone]['buyer']['address'] !== $row['address'] => __('Another row has this phone number with a different address.'),
                default => null,
            };

            if ($wrong !== null) {
                $problem($line, $wrong);

                continue;
            }

            $orders[$phone] ??= [
                'row' => $line,
                'buyer' => ['name' => mb_substr($row['name'], 0, 255), 'phone' => $phone, 'address' => mb_substr($row['address'], 0, 1000), 'note' => $row['note'] !== '' ? mb_substr($row['note'], 0, 1000) : null],
                'lines' => [],
            ];
            $orders[$phone]['lines'][$line] = ['product_id' => $item[0], 'variant_id' => $item[1], 'quantity' => $quantity, 'price' => $row['price'] !== '' ? $row['price'] : null];
        }

        foreach ($orders as $order) {
            try {
                $this->placement->quote($reseller, array_values($order['lines']), $order['buyer']['address']);
            } catch (ValidationException $exception) {
                $lines = array_keys($order['lines']);

                foreach ($exception->errors() as $key => $messages) {
                    // data.items.{index}.{field} points back at the row it came from.
                    $index = preg_match('/items\.(\d+)/', $key, $found) === 1 ? (int) $found[1] : 0;
                    $problem($lines[$index] ?? $order['row'], (string) ($messages[0] ?? ''));
                }
            }
        }

        return [$orders, $errors];
    }

    /** @param  list<string>  $messages */
    protected function fail(array $messages): never
    {
        throw ValidationException::withMessages(['file' => $messages]);
    }
}
