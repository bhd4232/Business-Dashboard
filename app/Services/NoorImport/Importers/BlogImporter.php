<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontBlogPost;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The blog. The database rows come first (they are what the website shows); then each article file of
 * articles/queue whose address is in neither the database nor the ERP comes in as a DRAFT, because the daily
 * workflow has most likely published the others already. A row flagged "sample" comes in as a draft too. The old
 * built-in sample posts of the website are never copied: only database rows and queue files are read.
 */
class BlogImporter extends Importer
{
    public function entity(): string
    {
        return 'blog';
    }

    public function run(ImportContext $context): void
    {
        $seen = [];

        foreach ($context->export->rows('BlogPost') as $row) {
            $id = (string) ($row['id'] ?? '');
            $title = (string) ($row['title'] ?? '');

            if ($id === '' || $title === '') {
                continue;
            }

            $slug = StorefrontBlogPost::normalizeSlug($row['slug'] ?? $title);
            $seen[$slug] = true;

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            if ($this->presentAs($context, $this->entity(), $id, $slug)) {
                continue;
            }

            $sample = (bool) ($row['isSample'] ?? false);

            if ($sample) {
                $context->report->note($this->entity(), __('Post ":slug" is flagged as a sample: imported as a draft.', ['slug' => $slug]));
            }

            // A post the old site had scheduled (status SCHEDULED, its date still to come) is published with that date: the
            // ERP shows a published post from its date, so it appears when the old site would have shown it.
            $published = in_array($row['status'] ?? 'DRAFT', ['PUBLISHED', 'SCHEDULED'], true) && ! $sample;

            $this->create($context, $id, function () use ($context, $row, $title, $slug, $published): StorefrontBlogPost {
                $post = StorefrontBlogPost::query()->create([
                    'title' => Str::limit($title, 255, ''),
                    'slug' => $slug,
                    'excerpt' => $this->text($row['excerpt'] ?? null),
                    'content' => (string) ($row['content'] ?? ''),
                    'cover_image' => $context->copyPublicFile($row['coverImage'] ?? null, 'storefront/blog', $this->entity()),
                    'cover_alt' => $this->text($row['coverAlt'] ?? null, 255),
                    'tags' => $this->text($row['tags'] ?? null, 255),
                    'author_name' => $this->text($row['authorName'] ?? null, 100),
                    'meta_title' => $this->text($row['metaTitle'] ?? null, 255),
                    'meta_description' => $this->text($row['metaDescription'] ?? null, 500),
                    'translations' => $this->translations($row, [
                        'title' => 'titleBn', 'excerpt' => 'excerptBn', 'content' => 'contentBn', 'cover_alt' => 'coverAltBn',
                        'tags' => 'tagsBn', 'meta_title' => 'metaTitleBn', 'meta_description' => 'metaDescriptionBn',
                    ]),
                    'is_published' => $published,
                    // A published post keeps the date the old site printed; one that never had a date takes the day it was written.
                    'published_at' => $published ? $this->date($row['publishedAt'] ?? null) ?? $this->date($row['createdAt'] ?? null) : null,
                ]);

                // The counters are not fillable: only a visitor's like or view changes them.
                $post->forceFill([
                    'likes_count' => max(0, (int) ($row['likesCount'] ?? 0)),
                    'views_count' => max(0, (int) ($row['viewsCount'] ?? 0)),
                ])->saveQuietly();

                return $post;
            });
        }

        $this->queuedArticles($context, $seen);
    }

    /**
     * @param  array<string, true>  $seen  addresses of the database rows
     */
    private function queuedArticles(ImportContext $context, array $seen): void
    {
        foreach ($context->export->queuedArticles() as $article) {
            $title = (string) ($article['title'] ?? '');
            $slug = StorefrontBlogPost::normalizeSlug($article['slug'] ?? $title);
            $entity = 'queued_article';

            if ($title === '' || $slug === '') {
                continue;
            }

            if ($context->known($entity, $slug) !== null) {
                $context->report->count($entity, ImportReport::EXISTING);

                continue;
            }

            if (isset($seen[$slug])) {
                // The database has this article (the workflow posted it): the file adds nothing.
                $context->report->count($entity, ImportReport::SKIPPED);

                continue;
            }

            if ($this->presentAs($context, $entity, $slug, $slug)) {
                continue;
            }

            try {
                $post = DB::transaction(fn (): StorefrontBlogPost => StorefrontBlogPost::query()->create([
                    'title' => Str::limit($title, 255, ''),
                    'slug' => $slug,
                    'excerpt' => $this->text($article['excerpt'] ?? null),
                    'content' => (string) ($article['content'] ?? ''),
                    'cover_image' => $context->copyPublicFile($article['coverImage'] ?? null, 'storefront/blog', $entity),
                    'tags' => $this->text($article['tags'] ?? null, 255),
                    'author_name' => $this->text($article['authorName'] ?? null, 100),
                    'meta_title' => $this->text($article['metaTitle'] ?? null, 255),
                    'meta_description' => $this->text($article['metaDescription'] ?? null, 500),
                    'translations' => $this->translations($article, [
                        'title' => 'titleBn', 'excerpt' => 'excerptBn', 'content' => 'contentBn', 'tags' => 'tagsBn',
                        'meta_title' => 'metaTitleBn', 'meta_description' => 'metaDescriptionBn',
                    ]),
                    'is_published' => false,
                    'published_at' => null,
                ]));

                $context->remember($entity, $slug, $post);
                $context->report->count($entity, ImportReport::CREATED);
            } catch (\Throwable $exception) {
                $context->report->count($entity, ImportReport::FAILED);
                $context->report->note($entity, __('Row :id was not imported: :reason', ['id' => $slug, 'reason' => Str::limit($exception->getMessage(), 200)]));
            }
        }
    }

    /** Whether the ERP has a post at this address already (Trash counts); remembers it so a re-run is quick. */
    private function presentAs(ImportContext $context, string $entity, string $sourceId, string $slug): bool
    {
        $present = StorefrontBlogPost::query()->withTrashed()->where('slug', $slug)->first();

        if ($present === null) {
            return false;
        }

        $context->remember($entity, $sourceId, $present);
        $context->report->count($entity, ImportReport::EXISTING);
        $context->report->note($entity, __('Post ":slug" already exists here (kept as it is).', ['slug' => $slug]));

        return true;
    }

    private function date(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse((string) $value) : null;
    }
}
