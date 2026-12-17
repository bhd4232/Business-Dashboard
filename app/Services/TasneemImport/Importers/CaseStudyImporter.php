<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontCaseStudy;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The verified customer reviews become case studies ("Verified reviews"), remembered by their address (slug).
 *
 * - The reviews the website kept in its code (`staticVerifiedReviews`) are the base; a database row with the same
 *   address and status approved lays its non-empty fields over it, as the website did (lib/db/verified-reviews.ts).
 *   The built-in ones look like sample content (stock portraits, a made-up phone), so each waits for the owner's yes in
 *   the review file; once confirmed it comes in approved, as the website showed it.
 * - A database row with an address of its own comes in with its own status (pending / approved / rejected).
 * - The built-in story sections are joined into one story; the built-in figures, specification list, audio note and
 *   phone numbers have no field here and are listed.
 */
class CaseStudyImporter extends TasneemImporter
{
    /** The Bangla column of each ERP field in a database row. */
    private const BANGLA = [
        'name' => 'nameBn', 'role' => 'roleBn', 'customer_company' => 'companyBn', 'location' => 'locationBn',
        'machine_model' => 'machineModelBn', 'headline' => 'headlineBn', 'summary' => 'summaryBn', 'story' => 'storyBn',
        'excerpt' => 'excerptBn',
    ];

    private const STORY_PARTS = ['background', 'sourcingSolution', 'installationCommissioning', 'productionPerformance', 'verdictRecommendation'];

    public function entity(): string
    {
        return 'case_study';
    }

    public function run(ImportContext $context): void
    {
        $export = $this->export($context);
        $rows = collect($export->rows('VerifiedReview'))->keyBy(fn (array $row): string => Str::slug((string) ($row['slug'] ?? '')));

        foreach ($export->items('staticVerifiedReviews') as $base) {
            $slug = Str::slug((string) ($base['slug'] ?? ''));

            if ($slug === '') {
                continue;
            }

            $overlay = $rows->pull($slug);
            $attributes = $this->fromStatic($base);

            if (is_array($overlay) && ($overlay['status'] ?? null) === StorefrontCaseStudy::STATUS_APPROVED) {
                $attributes = $this->overlay($attributes, $this->fromRow($overlay));
            } elseif (is_array($overlay)) {
                $context->report->note($this->entity(), __('Verified review ":slug": the database changes were not approved on the old site, so the built-in text is used.', ['slug' => $slug]));
            }

            if ($this->handled($context, $slug)) {
                continue;
            }

            $confirmed = $context->confirmed($this->entity(), $slug);
            $context->report->review($this->entity(), $slug, trim(($base['name'] ?? '?').', '.($base['company'] ?? '')).' — built-in review'.(is_array($overlay) ? ', changed in the database' : ''), $confirmed);

            if (! $confirmed) {
                $context->report->count($this->entity(), ImportReport::UNCONFIRMED);

                continue;
            }

            $this->noteUnmoved($context, $slug, $base);
            $this->make($context, $slug, $attributes + ['status' => StorefrontCaseStudy::STATUS_APPROVED]);
        }

        foreach ($rows as $slug => $row) {
            if ($slug === '' || trim((string) ($row['name'] ?? '')) === '' || $this->handled($context, $slug)) {
                continue;
            }

            $this->make($context, $slug, $this->fromRow($row) + ['status' => (string) ($row['status'] ?? StorefrontCaseStudy::STATUS_PENDING)]);
        }
    }

    /** Whether this address was imported before or is already here; counts it then. */
    private function handled(ImportContext $context, string $slug): bool
    {
        if ($context->known($this->entity(), $slug) !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return true;
        }

        $present = StorefrontCaseStudy::query()->withTrashed()->where('slug', $slug)->first();

        if ($present === null) {
            return false;
        }

        $context->remember($this->entity(), $slug, $present);
        $context->report->count($this->entity(), ImportReport::EXISTING);
        $context->report->note($this->entity(), __('Verified review ":slug" already exists here (kept as it is).', ['slug' => $slug]));

        return true;
    }

    /** @param array<string, mixed> $attributes */
    private function make(ImportContext $context, string $slug, array $attributes): void
    {
        $this->create($context, $slug, function () use ($context, $slug, $attributes): StorefrontCaseStudy {
            $gallery = [];

            foreach ($attributes['gallery'] ?? [] as $photo) {
                $path = $this->copy($context, $photo['url'], 'storefront/case-studies');

                if ($path !== null) {
                    $gallery[] = ['path' => $path, 'caption' => $photo['caption'], 'tag' => $photo['tag']];
                }
            }

            $video = $attributes['video_url'] ?? null;
            $local = $video !== null && $this->isSiteFile($video);

            return StorefrontCaseStudy::query()->create([
                'slug' => $slug,
                'name' => Str::limit((string) $attributes['name'], 191, ''),
                'role' => $this->text($attributes['role'] ?? null, 191),
                'customer_company' => $this->text($attributes['customer_company'] ?? null, 191),
                'location' => $this->text($attributes['location'] ?? null, 191),
                'district' => $this->text($attributes['district'] ?? null, 120),
                'machine_model' => $this->text($attributes['machine_model'] ?? null, 191),
                'rating' => (int) ($attributes['rating'] ?? 5),
                'headline' => $this->text($attributes['headline'] ?? null, 255),
                'summary' => $this->text($attributes['summary'] ?? null),
                'story' => $this->text($attributes['story'] ?? null),
                'excerpt' => $this->text($attributes['excerpt'] ?? null),
                'person_image' => $this->copy($context, $attributes['person_image'] ?? null, 'storefront/case-studies'),
                'gallery' => $gallery === [] ? null : $gallery,
                'video_type' => $attributes['video_type'] ?? null,
                'video_url' => $local ? null : $this->text($video, 500),
                'video_path' => $local ? $this->copy($context, $video, 'storefront/case-studies/videos') : null,
                'video_title' => $this->text($attributes['video_title'] ?? null, 191),
                'video_thumbnail' => $this->copy($context, $attributes['video_thumbnail'] ?? null, 'storefront/case-studies'),
                'status' => $attributes['status'],
                'translations' => $attributes['translations'] ?? null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function fromStatic(array $base): array
    {
        $story = is_array($base['fullStory'] ?? null) ? $base['fullStory'] : [];
        $video = is_array($base['video'] ?? null) ? $base['video'] : [];

        return [
            'name' => $base['name'] ?? '',
            'role' => $base['role'] ?? null,
            'customer_company' => $base['company'] ?? null,
            'location' => $base['location'] ?? null,
            'district' => $base['district'] ?? null,
            'machine_model' => $base['machineModel'] ?? null,
            'rating' => $base['rating'] ?? 5,
            'headline' => $base['headline'] ?? null,
            'summary' => $base['summary'] ?? null,
            'story' => implode("\n\n", array_filter(array_map(fn (string $part): string => trim((string) ($story[$part] ?? '')), self::STORY_PARTS))),
            'excerpt' => $base['shortExcerpt'] ?? null,
            'person_image' => $base['personImage'] ?? null,
            'gallery' => $this->gallery($base['gallery'] ?? []),
            'video_type' => $video['type'] ?? null,
            'video_url' => $video['url'] ?? null,
            'video_title' => $video['title'] ?? null,
            'video_thumbnail' => $video['thumbnail'] ?? null,
            'translations' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function fromRow(array $row): array
    {
        return [
            'name' => $row['name'] ?? '',
            'role' => $row['role'] ?? null,
            'customer_company' => $row['company'] ?? null,
            'location' => $row['location'] ?? null,
            'district' => $row['district'] ?? null,
            'machine_model' => $row['machineModel'] ?? null,
            'rating' => $row['rating'] ?? 5,
            'headline' => $row['headline'] ?? null,
            'summary' => $row['summary'] ?? null,
            'story' => $row['story'] ?? null,
            'excerpt' => $row['excerpt'] ?? null,
            'person_image' => $row['personImage'] ?? null,
            'gallery' => $this->gallery($row['gallery'] ?? []),
            'video_type' => $row['videoType'] ?? null,
            'video_url' => $row['videoUrl'] ?? null,
            'video_title' => $row['videoTitle'] ?? null,
            'video_thumbnail' => $row['videoThumbnail'] ?? null,
            'translations' => $this->translations($row, self::BANGLA),
        ];
    }

    /**
     * The database row's non-empty values win, as on the website.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overlay
     * @return array<string, mixed>
     */
    private function overlay(array $base, array $overlay): array
    {
        foreach ($overlay as $field => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $base[$field] = $value;
            }
        }

        return $base;
    }

    /** @return list<array{url: string, caption: ?string, tag: ?string}> */
    private function gallery(mixed $gallery): array
    {
        $photos = [];

        foreach ($this->list($gallery) as $photo) {
            $url = is_array($photo) ? trim((string) ($photo['url'] ?? '')) : '';

            if ($url !== '') {
                $photos[] = ['url' => $url, 'caption' => $this->text($photo['caption'] ?? null), 'tag' => $this->text($photo['tag'] ?? null)];
            }
        }

        return array_slice($photos, 0, StorefrontCaseStudy::MAX_GALLERY);
    }

    /** @param array<string, mixed> $base */
    private function noteUnmoved(ImportContext $context, string $slug, array $base): void
    {
        $parts = array_values(array_filter(['metrics', 'specs', 'audio', 'phone', 'whatsapp', 'verificationBadge', 'verificationDate'], fn (string $key): bool => filled($base[$key] ?? null)));

        if ($parts !== []) {
            $context->report->note($this->entity(), __('Verified review ":slug" has parts the ERP has no field for (not imported): :parts', ['slug' => $slug, 'parts' => implode(', ', $parts)]));
        }
    }
}
