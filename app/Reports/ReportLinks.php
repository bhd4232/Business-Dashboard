<?php

namespace App\Reports;

use App\Filament\Pages\Reports;

/** Links between reports: a figure or a name opens the report that explains it, keeping the period. */
final class ReportLinks
{
    /** @param  array<string, mixed>  $extra */
    public static function report(string $key, ReportFilters $filters, array $extra = []): string
    {
        return Reports::getUrl(array_filter([
            'report_type' => $key,
            'date_from' => $filters->from->toDateString(),
            'date_to' => $filters->to->toDateString(),
            ...$extra,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public static function product(int|string|null $productId, ReportFilters $filters): ?string
    {
        return $productId && ReportRegistry::find('product')?->canAccess()
            ? self::report('product', $filters, ['product_id' => (int) $productId])
            : null;
    }
}
