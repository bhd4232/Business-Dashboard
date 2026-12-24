<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

/**
 * Two columns with one name read as the same number on the page, and in the totals strip the second one
 * replaces the first (the totals are keyed by label). Bangla translations make this easy: "Cost" and
 * "Expenses" are both "খরচ".
 */
class ReportLabelsTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    public function test_no_report_uses_one_label_for_two_columns_in_either_language(): void
    {
        $this->actingAs(User::factory()->create());

        $product = Product::query()->create(['name' => 'Cap', 'sku' => 'CAP-1', 'unit' => 'pcs', 'cost_price' => 40, 'sale_price' => 100, 'price' => 100]);
        $supplier = Supplier::query()->create(['name' => 'Supplier']);

        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);

            foreach (ReportRegistry::all() as $key => $report) {
                $filters = ReportFilters::forReport($report, '2026-06-01', '2026-06-30', $supplier->getKey(), $product->getKey(), null);
                $columns = collect($report->columns($filters));

                $lists = [
                    'the screen table' => $columns->filter(fn (ReportColumn $column): bool => $column->onScreen),
                    'the files' => $columns->filter(fn (ReportColumn $column): bool => $column->inExport),
                ];

                foreach ($report->breakdowns($filters) as $breakdown) {
                    $lists["the {$breakdown->key} table"] = collect($breakdown->columns)->filter(fn (ReportColumn $column): bool => $column->onScreen);
                }

                foreach ($lists as $where => $list) {
                    $labels = $list->map(fn (ReportColumn $column): string => $column->label);
                    $this->assertSame([], $labels->duplicates()->values()->all(), "{$key} ({$locale}): {$where} repeats a column name.");
                }

                $cards = collect($report->metrics($filters))->map->label;
                $this->assertSame([], $cards->duplicates()->values()->all(), "{$key} ({$locale}): two cards have one name.");
            }
        }
    }
}
