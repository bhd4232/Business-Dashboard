<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Product;
use App\Models\ResellerExpense;
use App\Services\ResellerShopReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The portal's Profit report, My expenses and Stock insight pages for the StorX panel. Owner only. */
class ReportController extends ResellerApiController
{
    private const PER_PAGE = 20;

    public function __construct(protected ResellerShopReportService $report) {}

    public function show(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);

        return response()->json(['data' => collect($this->report->ranges())->map(fn (array $range, string $key): array => [
            'key' => $key,
            'from' => $range[0]->toDateString(),
            'to' => $range[1]->toDateString(),
        ] + $this->report->figures($reseller, ...$range))->values()->all()]);
    }

    /** Picked products, the lowest stock first. */
    public function stock(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $reseller = $this->reseller($request);
        $sold = $this->report->soldLast30Days($reseller);
        $page = $this->report->pickedProducts($reseller)->orderBy('stock')->orderBy('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(function (Product $product) use ($sold): array {
                $pieces = $sold[(int) $product->getKey()] ?? 0;

                return [
                    'id' => (int) $product->getKey(),
                    'name' => $product->translated('name'),
                    'image' => $this->photo($product),
                    'stock' => (int) $product->stock,
                    'sold' => $pieces,
                    'days_left' => $this->report->daysLeft((int) $product->stock, $pieces),
                ];
            })->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function expenses(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $page = ResellerExpense::query()->where('customer_id', $this->reseller($request)->getKey())
            ->orderByDesc('expense_date')->orderByDesc('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(fn (ResellerExpense $expense): array => [
                'id' => (int) $expense->getKey(),
                'title' => $expense->title,
                'amount' => (float) $expense->amount,
                'date' => $expense->expense_date->toDateString(),
                'note' => $expense->note,
            ])->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function addExpense(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $reseller = $this->reseller($request);

        return $this->once($request, 'expense', fn (): array => ['id' => (int) ResellerExpense::query()->create([
            'company_id' => $reseller->company_id,
            'customer_id' => $reseller->getKey(),
            'title' => trim($data['title']),
            'amount' => round((float) $data['amount'], 2),
            'expense_date' => Carbon::parse($data['date'])->toDateString(),
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
        ])->getKey()]);
    }

    public function deleteExpense(Request $request, int $expense): JsonResponse
    {
        ResellerExpense::query()->where('customer_id', $this->reseller($request)->getKey())->whereKey($expense)->firstOrFail()->delete();

        return response()->json(['ok' => true]);
    }
}
