<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Category;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Str;

/**
 * The product categories. A category that is already here, found by its address or by its name (Trash counts), is
 * kept as it is and the products go into it. The ERP lists categories by name, so the old manual order is not kept.
 */
class CategoryImporter extends Importer
{
    public function entity(): string
    {
        return 'category';
    }

    public function run(ImportContext $context): void
    {
        $orders = [];

        foreach ($context->export->rows('Category') as $row) {
            $id = (string) ($row['id'] ?? '');
            $name = trim((string) ($row['name'] ?? ''));

            if ($id === '' || $name === '') {
                continue;
            }

            $orders[(int) ($row['sortOrder'] ?? 0)] = true;

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $slug = Str::slug((string) ($row['slug'] ?? '')) ?: Str::slug($name) ?: 'category';
            $present = Category::query()->withTrashed()->where('slug', $slug)->first()
                ?? Category::query()->withTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

            if ($present !== null) {
                $context->remember($this->entity(), $id, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Category ":name" already exists here (kept as it is).', ['name' => $name]));

                continue;
            }

            $this->create($context, $id, fn (): Category => Category::query()->create([
                'name' => Str::limit($name, 255, ''),
                'slug' => $slug,
                'description' => $this->text($row['description'] ?? null),
                'image' => $context->copyPublicFile($row['image'] ?? null, 'categories', $this->entity()),
                'translations' => $this->translations($row, ['name' => 'nameBn', 'description' => 'descriptionBn']),
                'is_active' => (bool) ($row['isActive'] ?? true),
            ]));
        }

        if (count($orders) > 1) {
            $context->report->note($this->entity(), __('The old site listed categories in a manual order; the ERP lists them by name, so that order is not kept.'));
        }
    }
}
