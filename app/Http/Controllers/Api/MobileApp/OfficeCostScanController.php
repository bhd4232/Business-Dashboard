<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Jobs\ProcessExpenseScanJob;
use App\Models\Company;
use App\Models\ExpenseScan;
use App\Models\ExpenseScanItem;
use App\Models\User;
use App\Services\CompanyStorageService;
use App\Services\ExpenseScan\ExpenseScanConfigService;
use App\Services\ExpenseScan\ExpenseScanPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accounts Center → "Record a cost" → read it from a receipt photo (ERP audit A4). Not a new page: the cost form
 * gains one row. The photo goes through the website's own Smart Scan (ExpenseScan, ProcessExpenseScanJob — the same
 * AI settings and the same private storage), and saving goes through ExpenseScanPublisher, the web review page's
 * Publish: one expense per line read, all or nothing, with its checks (missing fields, an account that would go
 * negative). The person's own scans only; the web's Smart Scan permission plus the right to record a cost.
 */
class OfficeCostScanController extends OfficeAccountsController
{
    /** The photo size the web upload allows (10 MB). */
    public const MAX_KB = 10240;

    public static function canScan(User $user, Company $company): bool
    {
        return $user->canUseExpenseScan()
            && $user->canPerformModelAbility('create', \App\Models\Expense::class)
            && app(ExpenseScanConfigService::class)->isConfigured($company);
    }

    /** POST office/accounts/{company}/cost/scan (multipart `photo`): hands the photo to the AI. */
    public function read(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request): JsonResponse {
            if (! self::canScan($user, $company)) {
                return $this->forbidden();
            }

            return $this->attempt(function () use ($request, $company, $user): JsonResponse {
                $data = Validator::make($request->all(), [
                    'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB],
                ], ['photo.required' => __('The receipt photo must be uploaded.')])->validate();

                $file = $data['photo'];
                $extension = Str::of($file->guessExtension() ?: $file->getClientOriginalExtension())->lower()->replaceMatches('/[^a-z0-9]+/', '')->limit(12, '')->value();
                $stream = @fopen((string) $file->getRealPath(), 'rb');
                if (! is_resource($stream)) {
                    throw ValidationException::withMessages(['photo' => __('The photo could not be read. Please upload it again.')]);
                }

                try {
                    $path = app(CompanyStorageService::class)->putPrivate($company, 'expense-scans', (string) Str::ulid().($extension !== '' ? ".{$extension}" : ''), $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                $scan = ExpenseScan::query()->create([
                    'user_id' => $user->getKey(),
                    'image_paths' => [$path],
                    'status' => ExpenseScan::STATUS_PENDING,
                ]);
                ProcessExpenseScanJob::dispatch($scan->getKey());

                return response()->json($this->scanPayload($scan->fresh()));
            });
        });
    }

    /** GET office/accounts/{company}/cost/scan/{scan}: is the AI done, and what did it read. */
    public function show(Request $request, int $company, int $scan): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($scan): JsonResponse {
            $record = $this->ownScan($user, $company, $scan);

            return $record ? response()->json($this->scanPayload($record)) : $this->notFound();
        });
    }

    /**
     * POST office/accounts/{company}/cost/scan/{scan}/save: every line paid from `account_id`; a scan of one line
     * takes the form's own (possibly corrected) amount, date, category and note. Then the web's Publish.
     */
    public function save(Request $request, int $company, int $scan): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request, $scan): JsonResponse {
            $record = $this->ownScan($user, $company, $scan);
            if (! $record) {
                return $this->notFound();
            }

            return $this->attempt(function () use ($request, $record, $user): JsonResponse {
                $accounts = $this->book->accounts()->modelKeys();
                $categories = array_keys($this->book->costCategoryOptions());
                $items = $record->items()->get();
                $single = $items->count() === 1;
                $data = Validator::make($request->all(), [
                    'account_id' => ['required', 'integer', Rule::in($accounts)],
                    'amount' => [$single ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:999999999'],
                    'date' => [$single ? 'required' : 'nullable', 'date'],
                    'expense_category_id' => ['nullable', 'integer', Rule::in($categories)],
                    'new_category' => ['nullable', 'string', 'max:120'],
                    'note' => ['nullable', 'string', 'max:1000'],
                ])->validate();

                if (in_array($record->status, [ExpenseScan::STATUS_PENDING, ExpenseScan::STATUS_PROCESSING], true)) {
                    throw ValidationException::withMessages(['scan' => __('The AI is still reading the photo. Try again in a moment.')]);
                }

                $count = DB::transaction(function () use ($items, $single, $data, $record, $user): int {
                    foreach ($items as $item) {
                        /** @var ExpenseScanItem $item */
                        $fields = ['account_id' => (int) $data['account_id']];
                        if ($single) {
                            $category = filled($data['expense_category_id'] ?? null) ? (int) $data['expense_category_id'] : null;
                            $fields += [
                                'amount' => $data['amount'],
                                'expense_date' => $data['date'],
                                'expense_category_id' => $category,
                                'new_category_name' => $category ? null : (filled($data['new_category'] ?? null) ? trim((string) $data['new_category']) : $item->new_category_name),
                                'description' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                                'note' => null,
                            ];
                        }
                        $item->forceFill($fields)->save();
                    }

                    return app(ExpenseScanPublisher::class)->publish($record, $user);
                });

                return response()->json([
                    'ok' => true,
                    'message' => $count === 1 ? __('1 expense published') : __(':count expenses published', ['count' => $count]),
                ]);
            });
        });
    }

    protected function ownScan(User $user, Company $company, int $scan): ?ExpenseScan
    {
        if (! self::canScan($user, $company)) {
            return null;
        }

        return ExpenseScan::query()->where('user_id', $user->getKey())->whereKey($scan)->first();
    }

    /** @return array<string, mixed> */
    protected function scanPayload(ExpenseScan $scan): array
    {
        $items = $scan->items()->orderBy('sort_order')->get();
        $error = (string) $scan->error_message;

        return [
            'ok' => true,
            'id' => (int) $scan->getKey(),
            // pending / processing: ask again; ready: the lines; failed: the reason; published: already saved.
            'status' => (string) $scan->status,
            // The job's own sentences are kept in English and translated here; an AI service's answer stays as sent.
            'error' => $error !== '' ? __($error) : null,
            'lines' => $items->map(fn (ExpenseScanItem $item): array => [
                'date' => $item->expense_date?->toDateString(),
                'description' => $item->description,
                'amount' => $item->amount !== null ? $this->decimal($item->amount) : null,
                'category_id' => $item->expense_category_id ? (int) $item->expense_category_id : null,
                'new_category' => $item->new_category_name,
                'reference' => $item->reference,
                'note' => $item->note,
            ])->values()->all(),
        ];
    }
}
