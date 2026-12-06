<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontTestimonial;
use App\Services\NoorImport\ImportContext;
use Illuminate\Support\Str;

class TestimonialImporter extends GatedListImporter
{
    public function entity(): string
    {
        return 'testimonial';
    }

    protected function table(): string
    {
        return 'Testimonial';
    }

    protected function model(): string
    {
        return StorefrontTestimonial::class;
    }

    protected function label(array $row): string
    {
        return trim(($row['authorName'] ?? '?').' — "'.Str::limit((string) ($row['quote'] ?? ''), 60).'"');
    }

    protected function attributes(array $row, ImportContext $context): array
    {
        return [
            'quote' => (string) $row['quote'],
            'author_name' => (string) $row['authorName'],
            'author_role' => $this->text($row['authorRole'] ?? null),
            'author_company' => $this->text($row['company'] ?? null),
            'photo' => $context->copyPublicFile($row['photo'] ?? null, 'storefront/testimonials', $this->entity()),
            'translations' => $this->translations($row, [
                'quote' => 'quoteBn', 'author_name' => 'authorNameBn', 'author_role' => 'authorRoleBn', 'author_company' => 'companyBn',
            ]),
            'sort_order' => (int) ($row['sortOrder'] ?? 0),
            'is_active' => $this->active($row),
        ];
    }
}
