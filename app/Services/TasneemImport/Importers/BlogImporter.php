<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontBlogPost;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The blog: the database rows and the articles the website kept in its code (`staticBlogPosts`, only those the
 * database does not have). A post is remembered by its English address (`slug_en`).
 *
 * - A post without its own cover takes the one the website showed (`blogCovers`); a generated title card
 *   (`/blog-cover/<slug>`, a page and not a file) leaves the cover empty.
 * - Tags (a list) become the comma list. The blog `category` has no place here yet, counted; a Bangla address
 *   (`slug_bn`) becomes a redirect to the post (RedirectImporter).
 * - A post whose address is already here (Trash counts) is kept as it is.
 * - The text keeps the old site's addresses of pictures inside it; posts pointing to `/uploads/…` are listed, because
 *   those files are served by the old website only.
 */
class BlogImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'blog';
    }

    public function run(ImportContext $context): void
    {
        $export = $this->export($context);
        $covers = $export->section('blogCovers');
        $dropped = 0;
        $uploads = [];

        foreach (array_merge($export->rows('BlogPost'), $export->items('staticBlogPosts')) as $row) {
            $title = trim((string) ($row['title_en'] ?? '')) ?: trim((string) ($row['title_bn'] ?? ''));
            $slug = StorefrontBlogPost::normalizeSlug((string) (($row['slug_en'] ?? '') ?: $title));

            if ($title === '' || $slug === '') {
                continue;
            }

            if ($context->known($this->entity(), $slug) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $present = StorefrontBlogPost::query()->withTrashed()->where('slug', $slug)->first();

            if ($present !== null) {
                $context->remember($this->entity(), $slug, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Post ":slug" already exists here (kept as it is).', ['slug' => $slug]));

                continue;
            }

            if (filled($row['category'] ?? null)) {
                $dropped++;
            }

            if (preg_match('#/uploads/#', (string) ($row['body_en'] ?? '').(string) ($row['body_bn'] ?? '')) === 1) {
                $uploads[] = $slug;
            }

            $published = strtolower((string) ($row['status'] ?? 'draft')) === 'published';
            $tags = $this->texts($row['tags'] ?? []);

            $this->create($context, $slug, fn (): StorefrontBlogPost => StorefrontBlogPost::query()->create([
                'title' => Str::limit($title, 255, ''),
                'slug' => $slug,
                'excerpt' => $this->text($row['excerpt_en'] ?? null),
                'content' => (string) (($row['body_en'] ?? '') ?: ($row['body_bn'] ?? '')),
                'cover_image' => $this->cover($context, $row, $covers[(string) ($row['slug_en'] ?? '')] ?? null),
                'tags' => $tags === [] ? null : Str::limit(implode(', ', $tags), 255, ''),
                'author_name' => $this->text($row['author'] ?? null, 100),
                'meta_title' => $this->text($row['seo_title_en'] ?? null, 255),
                'meta_description' => $this->text($row['seo_desc_en'] ?? null, 500),
                'translations' => $this->bangla([
                    'title' => filled($row['title_en'] ?? null) ? ($row['title_bn'] ?? null) : null,
                    'excerpt' => $row['excerpt_bn'] ?? null,
                    'content' => filled($row['body_en'] ?? null) ? ($row['body_bn'] ?? null) : null,
                    'meta_title' => $this->text($row['seo_title_bn'] ?? null, 255),
                    'meta_description' => $this->text($row['seo_desc_bn'] ?? null, 500),
                ]),
                'is_published' => $published,
                'published_at' => $published ? ($this->date($row['published_at'] ?? null) ?? $this->date($row['createdAt'] ?? null) ?? now()) : null,
            ]));
        }

        if ($dropped > 0) {
            $context->report->note($this->entity(), __(':count posts had a blog category; the ERP blog has no categories yet, so they are not kept.', ['count' => $dropped]));
        }

        if ($uploads !== []) {
            $context->report->note($this->entity(), __('These posts show pictures from the old website\'s /uploads/ inside their text; those addresses work only while the old website serves them: :list', ['list' => implode(', ', $uploads)]));
        }
    }

    /** @param array<string, mixed> $row */
    private function cover(ImportContext $context, array $row, mixed $assigned): ?string
    {
        $own = trim((string) ($row['cover_image'] ?? ''));
        $cover = $own !== '' ? $own : (is_string($assigned) ? trim($assigned) : '');

        if ($cover === '' || str_starts_with($cover, '/blog-cover/')) {
            return null;
        }

        return $this->copy($context, $cover, 'storefront/blog');
    }
}
