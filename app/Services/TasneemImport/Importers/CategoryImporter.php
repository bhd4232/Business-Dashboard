<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\Category;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The machine categories: the database rows and the categories the website kept in its code (`staticCategories`,
 * only those the database does not have). A category is remembered by its address (slug), which is also how a machine
 * names its category.
 *
 * - A category already here, found by its address or its name (Trash counts), is kept as it is and the machines go
 *   into it.
 * - The old "typical gauge" becomes the key fact and the "common applications" the tags (both with Bangla when there
 *   is one); the tagline comes too.
 * - Parent and child (one level): the static category names its parent; for a database category the machines say it
 *   (`mainCategory` above `subCategory`). Only a category made by this run gets its parent set, never one staff made.
 * - The old `icon` is a short text, or a picture: a picture is copied as the category picture.
 */
class CategoryImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'category';
    }

    public function run(ImportContext $context): void
    {
        $export = $this->export($context);
        $parents = $this->parentsFromMachines($export->rows('Machine'));
        $made = [];

        $rows = array_merge(
            array_map(fn (array $row): array => $row + ['_static' => false], $export->rows('Category')),
            array_map(fn (array $row): array => $row + ['_static' => true], $export->items('staticCategories')),
        );

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $slug = Str::slug((string) ($row['slug'] ?? '')) ?: Str::slug($name);

            if ($slug === '' || $name === '') {
                continue;
            }

            $parent = Str::slug((string) ($row['_static'] ? ($row['parentCategory'] ?? '') : ($parents[$slug] ?? '')));

            if ($context->known($this->entity(), $slug) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $present = Category::query()->withTrashed()->where('slug', $slug)->first()
                ?? Category::query()->withTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

            if ($present !== null) {
                $context->remember($this->entity(), $slug, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Category ":name" already exists here (kept as it is).', ['name' => $name]));

                continue;
            }

            $category = $this->create($context, $slug, fn (): Category => Category::query()->create($this->attributes($context, $row, $name, $slug)));

            if ($category !== null && $parent !== '' && $parent !== $slug) {
                $made[$slug] = [$category, $parent];
            }
        }

        $this->linkParents($context, $made);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributes(ImportContext $context, array $row, string $name, string $slug): array
    {
        $icon = trim((string) ($row['icon'] ?? ''));
        $picture = $icon !== '' && $this->isSiteFile($icon) || preg_match('#^https?://#i', $icon) === 1;
        $tags = $this->texts($row['commonApplications'] ?? []);
        $tagsBn = $this->texts($row['commonApplications_bn'] ?? []);

        return [
            'name' => Str::limit($name, 255, ''),
            'slug' => $slug,
            'description' => $this->text($row['description'] ?? null),
            'tagline' => $this->text($row['tagline'] ?? null, 255),
            'key_fact' => $this->text($row['typicalGauge'] ?? null, 120),
            'tags' => $tags === [] ? null : implode(', ', $tags),
            'icon' => $picture ? null : $this->text($icon, 80),
            'image' => $picture ? $this->copy($context, $icon, 'categories') : null,
            'translations' => $this->bangla([
                'name' => $row['name_bn'] ?? null,
                'description' => $row['description_bn'] ?? null,
                'tagline' => $row['tagline_bn'] ?? null,
                'key_fact' => $row['typicalGauge_bn'] ?? null,
                'tags' => $tagsBn === [] ? null : implode(', ', $tagsBn),
            ]),
            'is_active' => true,
        ];
    }

    /**
     * The categories the machines put under another one: subCategory => mainCategory.
     *
     * @param  list<array<string, mixed>>  $machines
     * @return array<string, string>
     */
    private function parentsFromMachines(array $machines): array
    {
        $parents = [];

        foreach ($machines as $machine) {
            $main = Str::slug((string) ($machine['mainCategory'] ?? ''));
            $sub = Str::slug((string) ($machine['subCategory'] ?? ''));

            if ($main !== '' && $sub !== '' && $main !== $sub) {
                $parents[$sub] ??= $main;
            }
        }

        return $parents;
    }

    /**
     * Puts each category made in this run under its parent (one level: a parent that has a parent itself is not used).
     *
     * @param  array<string, array{0: Category, 1: string}>  $made
     */
    private function linkParents(ImportContext $context, array $made): void
    {
        foreach ($made as $slug => [$category, $parentSlug]) {
            $known = $context->known($this->entity(), $parentSlug);
            $parent = $known !== null
                ? Category::query()->withTrashed()->find($known->record_id)
                : Category::query()->withTrashed()->where('slug', $parentSlug)->first();

            if ($parent === null || $parent->parent_id !== null || $parent->getKey() === $category->getKey()) {
                $context->report->note($this->entity(), __('Category ":slug" belongs under ":parent", which is not here as a top-level category: left at the top level.', ['slug' => $slug, 'parent' => $parentSlug]));

                continue;
            }

            $category->parent_id = $parent->getKey();
            $category->save();
        }
    }
}
