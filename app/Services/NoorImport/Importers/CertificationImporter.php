<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontCertification;
use App\Services\NoorImport\ImportContext;

class CertificationImporter extends GatedListImporter
{
    public function entity(): string
    {
        return 'certification';
    }

    protected function table(): string
    {
        return 'Certification';
    }

    protected function model(): string
    {
        return StorefrontCertification::class;
    }

    protected function label(array $row): string
    {
        return trim(($row['name'] ?? '?').(filled($row['issuer'] ?? null) ? ' — '.$row['issuer'] : ''));
    }

    protected function attributes(array $row, ImportContext $context): array
    {
        return [
            'name' => (string) $row['name'],
            'issuer' => $this->text($row['issuer'] ?? null),
            'description' => $this->text($row['description'] ?? null),
            'image' => $context->copyPublicFile($row['image'] ?? null, 'storefront/certifications', $this->entity()),
            'translations' => $this->translations($row, ['name' => 'nameBn', 'issuer' => 'issuerBn', 'description' => 'descriptionBn']),
            'sort_order' => (int) ($row['sortOrder'] ?? 0),
            'is_active' => $this->active($row),
        ];
    }
}
