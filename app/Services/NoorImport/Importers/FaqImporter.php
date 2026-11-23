<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontFaq;
use App\Services\NoorImport\ImportContext;
use Illuminate\Support\Str;

class FaqImporter extends GatedListImporter
{
    public function entity(): string
    {
        return 'faq';
    }

    protected function table(): string
    {
        return 'FaqItem';
    }

    protected function model(): string
    {
        return StorefrontFaq::class;
    }

    protected function label(array $row): string
    {
        return Str::limit((string) ($row['question'] ?? '?'), 90);
    }

    protected function attributes(array $row, ImportContext $context): array
    {
        return [
            'question' => (string) $row['question'],
            'answer' => (string) $row['answer'],
            'translations' => $this->translations($row, ['question' => 'questionBn', 'answer' => 'answerBn']),
            'sort_order' => (int) ($row['sortOrder'] ?? 0),
            'is_active' => $this->active($row),
        ];
    }
}
