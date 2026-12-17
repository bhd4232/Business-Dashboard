<?php

namespace App\Services;

use App\Support\SpreadsheetCsv;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Bring in old data" in the Trade Portal (BUILD-BRIEF.md phase 2): the old
 * books as a CSV or Excel file, read by the ERP's own importers —
 * CustomerCsvService for buyers with their old due (opening_balance) and
 * ProductCsvService for items with the stock on the shelf. A whole file is
 * refused when one row is wrong, so nothing is half done.
 *
 * Items: a row without a SKU gets one from its name ("TRD-" + the name), so
 * the same file brought in twice updates the same items; a row without a
 * sale price gets 0.
 */
class TradeImportService
{
    public const BUYER_HEADINGS = ['name', 'phone', 'address', 'opening_balance'];

    public const ITEM_HEADINGS = ['name', 'unit', 'sale_price', 'cost_price', 'stock', 'reorder_level'];

    /** The two kinds of file, and the method that brings each in. */
    public const KINDS = ['buyers' => 'importBuyers', 'items' => 'importItems'];

    /** The file types the upload takes (ImportOldData's FileUpload, and the app). */
    public const ACCEPTED_TYPES = ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.oasis.opendocument.spreadsheet'];

    /** The largest file, in KB: the web upload's limit (config/livewire.php temporary_file_upload rules), also used by the app. */
    public const MAX_FILE_KB = 12288;

    /**
     * One "Bring in" press, answered as the web page answers it: a wrong file type,
     * the rows to fix (the first 8, then "…"), or how many came in new / updated.
     * Used by ImportOldData and by the app (Manager portal), so both say the same.
     *
     * @return array{ok: bool, title: string, body: string|null, errors: list<string>, created: int, updated: int}
     */
    public function bringIn(string $kind, string $path, ?string $extension): array
    {
        $method = self::KINDS[$kind] ?? throw new InvalidArgumentException("Unknown import kind [{$kind}].");
        $extension = strtolower((string) $extension);
        $answer = ['ok' => false, 'title' => '', 'body' => null, 'errors' => [], 'created' => 0, 'updated' => 0];

        if (! in_array($extension, SpreadsheetCsv::EXTENSIONS, true)) {
            return [...$answer, 'title' => __('Use a .csv or .xlsx file.')];
        }

        try {
            $result = $this->{$method}($path, $extension);
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->map(fn ($message): string => (string) $message)->values();

            return [
                ...$answer,
                'title' => __('Nothing was brought in. Fix these rows and try again:'),
                'body' => $messages->take(8)->implode("\n").($messages->count() > 8 ? "\n…" : ''),
                'errors' => $messages->all(),
            ];
        }

        return [
            ...$answer,
            'ok' => true,
            'title' => __('Done: :created new, :updated updated.', ['created' => $result['created'], 'updated' => $result['updated']]),
            'created' => (int) $result['created'],
            'updated' => (int) $result['updated'],
        ];
    }

    /** The sample file of one kind (the web's "Sample file" button). */
    public function sampleFor(string $kind): StreamedResponse
    {
        return match ($kind) {
            'buyers' => $this->buyerSample(),
            'items' => $this->itemSample(),
            default => throw new InvalidArgumentException("Unknown import kind [{$kind}]."),
        };
    }

    /** @return array{created: int, updated: int} */
    public function importBuyers(string $path, ?string $extension): array
    {
        return $this->withCsv($path, $extension, fn (string $csv): array => app(CustomerCsvService::class)->import($csv));
    }

    /** @return array{created: int, updated: int} */
    public function importItems(string $path, ?string $extension): array
    {
        return $this->withCsv($path, $extension, function (string $csv): array {
            $prepared = $this->withItemDefaults($csv);

            try {
                return app(ProductCsvService::class)->import($prepared);
            } finally {
                @unlink($prepared);
            }
        });
    }

    public function buyerSample(): StreamedResponse
    {
        return $this->sample('old-buyers-and-dues.csv', self::BUYER_HEADINGS, ['Madina Knitwear', '01711000000', 'BSCIC, Narayanganj', '600000']);
    }

    public function itemSample(): StreamedResponse
    {
        return $this->sample('items-and-stock.csv', self::ITEM_HEADINGS, ['Circular knitting machine 34x72F', 'set', '750000', '520000', '3', '1']);
    }

    /**
     * @param  callable(string): array{created: int, updated: int}  $import
     * @return array{created: int, updated: int}
     */
    protected function withCsv(string $path, ?string $extension, callable $import): array
    {
        $csv = SpreadsheetCsv::toCsvPath($path, $extension);

        try {
            return $import($csv);
        } finally {
            if ($csv !== $path) {
                @unlink($csv);
            }
        }
    }

    /** A copy of the CSV with the sku and sale_price columns filled where empty. */
    protected function withItemDefaults(string $csv): string
    {
        $in = fopen($csv, 'r');
        $outPath = tempnam(sys_get_temp_dir(), 'trade-items-');
        $out = fopen($outPath, 'w');

        $headings = array_map(fn ($heading): string => Str::of((string) $heading)->replace("\xEF\xBB\xBF", '')->trim()->lower()->replace([' ', '-'], '_')->toString(), fgetcsv($in) ?: []);

        foreach (['sku', 'sale_price'] as $column) {
            if (! in_array($column, $headings, true)) {
                $headings[] = $column;
            }
        }

        $positions = array_flip($headings);
        fputcsv($out, $headings);

        while (($row = fgetcsv($in)) !== false) {
            $row = array_pad($row, count($headings), '');
            $name = trim((string) ($row[$positions['name'] ?? -1] ?? ''));

            if (trim((string) $row[$positions['sku']]) === '' && $name !== '') {
                $row[$positions['sku']] = 'TRD-'.(Str::upper(Str::limit(Str::slug($name), 40, '')) ?: substr(md5($name), 0, 10));
            }

            if (trim((string) $row[$positions['sale_price']]) === '' && $name !== '') {
                $row[$positions['sale_price']] = '0';
            }

            fputcsv($out, $row);
        }

        fclose($in);
        fclose($out);

        return $outPath;
    }

    /** @param  list<string>  $headings  @param  list<string>  $example */
    protected function sample(string $filename, array $headings, array $example): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $example): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headings);
            fputcsv($handle, $example);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
