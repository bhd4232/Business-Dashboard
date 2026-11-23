<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontPartner;
use App\Services\NoorImport\ImportContext;

class PartnerImporter extends GatedListImporter
{
    public function entity(): string
    {
        return 'partner';
    }

    protected function table(): string
    {
        return 'Partner';
    }

    protected function model(): string
    {
        return StorefrontPartner::class;
    }

    protected function label(array $row): string
    {
        return trim(($row['name'] ?? '?').(filled($row['url'] ?? null) ? ' — '.$row['url'] : ''));
    }

    protected function attributes(array $row, ImportContext $context): array
    {
        return [
            'name' => (string) $row['name'],
            'logo' => $context->copyPublicFile($row['logo'] ?? null, 'storefront/partners', $this->entity()),
            'url' => $this->text($row['url'] ?? null, 500),
            'sort_order' => (int) ($row['sortOrder'] ?? 0),
            'is_active' => $this->active($row),
        ];
    }
}
