<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontStat;
use App\Services\NoorImport\ImportContext;

class StatImporter extends GatedListImporter
{
    public function entity(): string
    {
        return 'stat';
    }

    protected function table(): string
    {
        return 'Stat';
    }

    protected function model(): string
    {
        return StorefrontStat::class;
    }

    protected function label(array $row): string
    {
        return trim(($row['prefix'] ?? '').($row['value'] ?? '?').($row['suffix'] ?? '').' '.($row['label'] ?? ''));
    }

    protected function attributes(array $row, ImportContext $context): array
    {
        return [
            'label' => (string) $row['label'],
            'value' => (float) ($row['value'] ?? 0),
            'prefix' => $this->text($row['prefix'] ?? null),
            'suffix' => $this->text($row['suffix'] ?? null),
            'description' => $this->text($row['description'] ?? null),
            'translations' => $this->translations($row, ['label' => 'labelBn', 'description' => 'descriptionBn']),
            'sort_order' => (int) ($row['sortOrder'] ?? 0),
            'is_active' => $this->active($row),
        ];
    }
}
