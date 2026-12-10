<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontProject;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Str;

/**
 * The finished projects. A project whose address already exists here (even in Trash) is not touched. A row flagged
 * "sample" comes in switched off, for the owner to look at before it is shown. The old `gallery` and `clientLogo`
 * have no field here: a row that holds either is listed, so nothing is lost without the owner seeing it.
 */
class ProjectImporter extends Importer
{
    public function entity(): string
    {
        return 'project';
    }

    public function run(ImportContext $context): void
    {
        foreach ($context->export->rows('Project') as $row) {
            $id = (string) ($row['id'] ?? '');
            $title = (string) ($row['title'] ?? '');

            if ($id === '' || $title === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $slug = StorefrontProject::normalizeSlug($row['slug'] ?? $title);
            $present = StorefrontProject::query()->withTrashed()->where('slug', $slug)->first();

            if ($present !== null) {
                $context->remember($this->entity(), $id, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Project ":slug" already exists here (kept as it is).', ['slug' => $slug]));

                continue;
            }

            $this->noteUnmovedColumns($context, $row, $slug);

            $sample = (bool) ($row['isSample'] ?? false);

            if ($sample) {
                $context->report->note($this->entity(), __('Project ":slug" is flagged as a sample: imported switched off.', ['slug' => $slug]));
            }

            $this->create($context, $id, fn (): StorefrontProject => StorefrontProject::query()->create([
                'title' => Str::limit($title, 191, ''),
                'slug' => $slug,
                'client_name' => $this->text($row['clientName'] ?? null, 191),
                'location' => $this->text($row['location'] ?? null, 191),
                'project_type' => $this->text($row['projectType'] ?? null, 120),
                'products_supplied' => $this->text($row['productsSupplied'] ?? null),
                'capacity' => $this->text($row['capacity'] ?? null, 120),
                'completion_date' => $this->text($row['completionDate'] ?? null, 60),
                'summary' => $this->text($row['summary'] ?? null),
                'image' => $context->copyPublicFile($row['image'] ?? null, 'storefront/projects', $this->entity()),
                'translations' => $this->translations($row, [
                    'title' => 'titleBn', 'client_name' => 'clientNameBn', 'location' => 'locationBn', 'project_type' => 'projectTypeBn',
                    'products_supplied' => 'productsSuppliedBn', 'capacity' => 'capacityBn', 'summary' => 'summaryBn',
                ]),
                'sort_order' => (int) ($row['sortOrder'] ?? 0),
                'is_active' => (bool) ($row['isPublished'] ?? false) && ! $sample,
            ]));
        }
    }

    /** @param array<string, mixed> $row */
    private function noteUnmovedColumns(ImportContext $context, array $row, string $slug): void
    {
        foreach (['gallery' => __('a gallery'), 'clientLogo' => __('a client logo')] as $column => $what) {
            $value = trim((string) ($row[$column] ?? ''));

            if ($value !== '' && $value !== '[]' && $value !== 'null') {
                $context->report->note($this->entity(), __('Project ":slug" has :what that the ERP has no field for (not imported): :value', [
                    'slug' => $slug,
                    'what' => $what,
                    'value' => Str::limit($value, 200),
                ]));
            }
        }
    }
}
