<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontTestimonial;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The visitors' reviews (Review) become testimonials written by a visitor: an approved one is shown, a pending one
 * comes in switched off (turning it on is the approval, as for a review sent through the new site). A rejected one is
 * not imported (counted as skipped).
 */
class TestimonialImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'testimonial';
    }

    public function run(ImportContext $context): void
    {
        $rejected = 0;

        foreach ($context->export->rows('Review') as $row) {
            $id = (string) ($row['id'] ?? '');
            $name = trim((string) ($row['name'] ?? ''));
            $message = trim((string) ($row['message'] ?? ''));

            if ($id === '' || $name === '' || $message === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $status = strtolower(trim((string) ($row['status'] ?? 'pending')));

            if ($status === 'rejected') {
                $rejected++;
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $this->create($context, $id, function () use ($row, $name, $message, $status): StorefrontTestimonial {
                $testimonial = new StorefrontTestimonial([
                    'quote' => $message,
                    'author_name' => Str::limit($name, 191, ''),
                    'author_company' => $this->text($row['company'] ?? null, 191),
                    'rating' => max(1, min(5, (int) ($row['rating'] ?? 5))),
                    'source' => StorefrontTestimonial::SOURCE_VISITOR,
                    'sort_order' => 0,
                    'is_active' => $status === 'approved',
                ]);

                if (($created = $this->date($row['createdAt'] ?? null)) !== null) {
                    $testimonial->created_at = $created;
                }

                $testimonial->save();

                return $testimonial;
            });
        }

        if ($rejected > 0) {
            $context->report->note($this->entity(), __(':count reviews rejected on the old site are not imported.', ['count' => $rejected]));
        }
    }
}
