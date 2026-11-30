<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Product;
use App\Models\ProductReview;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The reviews visitors left on products. Each keeps its status (pending, approved, rejected: a pending one still waits
 * for the owner, an approved one is shown), its rating and the date it was written. A review whose product was not
 * imported (a demo product the owner did not confirm, or one that failed) is skipped and counted, because a review
 * means nothing without the product. The old "written by the admin / by a visitor" mark is not kept.
 */
class ProductReviewImporter extends Importer
{
    private const STATUSES = [
        'PENDING' => ProductReview::STATUS_PENDING,
        'APPROVED' => ProductReview::STATUS_APPROVED,
        'REJECTED' => ProductReview::STATUS_REJECTED,
    ];

    public function entity(): string
    {
        return 'product_review';
    }

    public function run(ImportContext $context): void
    {
        $withoutProduct = 0;

        foreach ($context->export->rows('ProductReview') as $row) {
            $id = (string) ($row['id'] ?? '');
            $author = trim((string) ($row['authorName'] ?? ''));
            $body = trim((string) ($row['body'] ?? ''));

            if ($id === '' || $author === '' || $body === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $known = $context->known('product', (string) ($row['productId'] ?? ''));
            $product = $known !== null ? Product::query()->withTrashed()->find($known->record_id) : null;

            if ($product === null) {
                $withoutProduct++;
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $this->create($context, $id, function () use ($row, $product, $author, $body): ProductReview {
                $review = new ProductReview([
                    'product_id' => $product->getKey(),
                    'customer_name' => Str::limit($author, 255, ''),
                    'title' => $this->text($row['title'] ?? null, 150),
                    'author_role' => $this->text($row['authorRole'] ?? null, 100),
                    'company_name' => $this->text($row['company'] ?? null, 100),
                    'rating' => min(5, max(1, (int) ($row['rating'] ?? 5))),
                    'comment' => $body,
                    'status' => self::STATUSES[strtoupper((string) ($row['status'] ?? ''))] ?? ProductReview::STATUS_PENDING,
                ]);

                // A review keeps the day it was written.
                if (filled($row['createdAt'] ?? null)) {
                    $review->created_at = Carbon::parse((string) $row['createdAt']);
                }

                $review->save();

                return $review;
            });
        }

        if ($withoutProduct > 0) {
            $context->report->note($this->entity(), __(':count reviews were skipped because their product is not imported (a demo product that was not confirmed, or one that failed).', ['count' => $withoutProduct]));
        }
    }
}
