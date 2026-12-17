<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\Category;
use App\Models\StorefrontProject;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The website's gallery of installations (GalleryItem) becomes website projects with a picture or a video.
 *
 * - The website filled its empty gallery once from a built-in seed (`gallerySeed`). Seed items, whether they are
 *   already rows or not, look like sample content: each waits for the owner's yes in the review file. A seed item that
 *   is not a row while the gallery table has rows was never shown and is skipped.
 * - A picture item: `file` is the picture (`thumbnail` kept only when it differs). A video item: an uploaded file is
 *   copied as the video file, a link (YouTube, Drive) is kept as the video link, `thumbnail` is the still picture.
 * - `installedDate` is the completion date, `relatedCategory` the machine category, `published` the switch.
 * - The address is made from the title; one already here (Trash counts) is kept as it is.
 */
class ProjectImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'project';
    }

    public function run(ImportContext $context): void
    {
        $export = $this->export($context);
        $rows = $export->rows('GalleryItem');
        $seed = collect($export->items('gallerySeed'))->keyBy(fn (array $item): string => (string) ($item['id'] ?? ''));
        $slugs = [];
        $unseen = 0;

        $items = array_map(fn (array $row): array => $row + ['_seed' => $seed->has((string) ($row['id'] ?? ''))], $rows);

        foreach ($seed as $id => $item) {
            if (collect($rows)->contains(fn (array $row): bool => (string) ($row['id'] ?? '') === $id)) {
                continue;
            }

            if ($rows !== []) {
                $unseen++;

                continue;
            }

            $items[] = $item + ['_seed' => true];
        }

        foreach ($items as $row) {
            $id = (string) ($row['id'] ?? '');
            $title = trim((string) ($row['title_en'] ?? '')) ?: trim((string) ($row['title_bn'] ?? ''));

            if ($id === '' || $title === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            if ($row['_seed']) {
                $confirmed = $context->confirmed($this->entity(), $id);
                $state = ($row['published'] ?? true) ? 'shown on the old site' : 'hidden on the old site';
                $context->report->review($this->entity(), $id, Str::limit($title, 90)." ({$state}; built-in gallery seed)", $confirmed);

                if (! $confirmed) {
                    $context->report->count($this->entity(), ImportReport::UNCONFIRMED);

                    continue;
                }
            }

            $slug = $this->slug($title, $slugs);
            $present = StorefrontProject::query()->withTrashed()->where('slug', $slug)->first();

            if ($present !== null) {
                $context->remember($this->entity(), $id, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Project ":slug" already exists here (kept as it is).', ['slug' => $slug]));

                continue;
            }

            $slugs[$slug] = true;

            $this->create($context, $id, fn (): StorefrontProject => StorefrontProject::query()->create($this->attributes($context, $row, $title, $slug)));
        }

        if ($unseen > 0) {
            $context->report->count($this->entity(), ImportReport::SKIPPED, $unseen);
            $context->report->note($this->entity(), __(':count items of the built-in gallery seed were never shown (the gallery table had rows) and are skipped.', ['count' => $unseen]));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributes(ImportContext $context, array $row, string $title, string $slug): array
    {
        $video = strtolower((string) ($row['type'] ?? 'image')) === 'video';
        $file = trim((string) ($row['file'] ?? ''));
        $thumbnail = trim((string) ($row['thumbnail'] ?? ''));
        $local = $file !== '' && $this->isSiteFile($file);

        return [
            'title' => Str::limit($title, 191, ''),
            'slug' => $slug,
            'summary' => $this->text($row['description_en'] ?? null),
            'location' => $this->text($row['location'] ?? null, 191),
            'completion_date' => $this->text($row['installedDate'] ?? null, 60),
            'media_type' => $video ? StorefrontProject::MEDIA_VIDEO : StorefrontProject::MEDIA_IMAGE,
            'image' => $video ? null : $this->copy($context, $file, 'storefront/projects'),
            'video_path' => $video && $local ? $this->copy($context, $file, 'storefront/projects/videos') : null,
            'video_url' => $video && ! $local ? $this->text($file, 500) : null,
            'thumbnail' => $thumbnail !== '' && ($video || $thumbnail !== $file) ? $this->copy($context, $thumbnail, 'storefront/projects') : null,
            'category_id' => $this->category($context, $row),
            'translations' => $this->bangla([
                'title' => filled($row['title_en'] ?? null) ? ($row['title_bn'] ?? null) : null,
                'summary' => $row['description_bn'] ?? null,
            ]),
            'sort_order' => max(0, (int) ($row['sortOrder'] ?? 0)),
            'is_active' => (bool) ($row['published'] ?? true),
        ];
    }

    /** @param array<string, true> $taken addresses made in this run */
    private function slug(string $title, array $taken): string
    {
        $base = StorefrontProject::normalizeSlug($title);
        $slug = $base;
        $suffix = 2;

        // Two gallery items with the same title are two projects, not one.
        while (isset($taken[$slug])) {
            $slug = Str::limit($base, 115, '').'-'.$suffix++;
        }

        return $slug;
    }

    /** @param array<string, mixed> $row */
    private function category(ImportContext $context, array $row): ?int
    {
        $slug = Str::slug((string) ($row['relatedCategory'] ?? ''));

        if ($slug === '') {
            return null;
        }

        $known = $context->known('category', $slug);

        return ($known !== null ? Category::query()->find($known->record_id) : Category::query()->where('slug', $slug)->first())?->getKey();
    }
}
