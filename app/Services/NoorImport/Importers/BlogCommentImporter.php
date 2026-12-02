<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Str;

/**
 * The comments under the website's blog articles (`BlogComment`, Noor Solar move, website main of 2026-12-01). A comment
 * keeps its author, company, text, likes, date and status (shown, waiting, hidden), and a reply keeps pointing at the
 * comment it answered. A comment of an article that was not imported (a sample that stayed a draft is still imported, so
 * its comments are too) has no home here and is counted, not imported. Replies are linked in a second pass, so the
 * order of the rows does not matter.
 */
class BlogCommentImporter extends Importer
{
    /** Old status => the ERP's. */
    private const STATUSES = [
        'APPROVED' => StorefrontBlogComment::STATUS_APPROVED,
        'PENDING' => StorefrontBlogComment::STATUS_PENDING,
        'HIDDEN' => StorefrontBlogComment::STATUS_HIDDEN,
    ];

    public function entity(): string
    {
        return 'blog_comment';
    }

    public function run(ImportContext $context): void
    {
        $rows = $context->export->rows('BlogComment');
        $posts = collect($context->export->rows('BlogPost'))->keyBy(fn (array $row): string => (string) ($row['id'] ?? ''));
        $created = [];

        usort($rows, fn (array $a, array $b): int => strcmp((string) ($a['createdAt'] ?? ''), (string) ($b['createdAt'] ?? '')));

        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            $author = $this->text($row['authorName'] ?? null, 80);
            $content = $this->text($row['content'] ?? null, 2000);

            if ($id === '' || $author === null || $content === null) {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $post = $this->post($context, $row, $posts->all());

            if ($post === null) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $comment = $this->create($context, $id, function () use ($row, $post, $author, $content): StorefrontBlogComment {
                $comment = new StorefrontBlogComment([
                    'storefront_blog_post_id' => $post->getKey(),
                    'author_name' => $author,
                    'author_email' => $this->text($row['authorEmail'] ?? null, 190),
                    'company_name' => $this->text($row['company'] ?? null, 100),
                    'content' => $content,
                    'status' => self::STATUSES[strtoupper(trim((string) ($row['status'] ?? 'APPROVED')))] ?? StorefrontBlogComment::STATUS_APPROVED,
                ]);
                $comment->likes_count = max(0, (int) ($row['likesCount'] ?? 0));
                $comment->created_at = $this->dateOf($row['createdAt'] ?? null) ?? now();
                $comment->updated_at = $comment->created_at;
                $comment->save();

                return $comment;
            });

            if ($comment !== null) {
                $created[$id] = ['comment' => $comment, 'parent' => $this->text($row['parentId'] ?? null, 64)];
            }
        }

        // Second pass: a reply points at the comment it answered, once that comment is here.
        foreach ($created as $entry) {
            if ($entry['parent'] === null) {
                continue;
            }

            $parent = $context->known($this->entity(), $entry['parent']);

            if ($parent !== null && $parent->record_id !== $entry['comment']->getKey()) {
                $entry['comment']->forceFill(['parent_id' => $parent->record_id])->saveQuietly();
            }
        }
    }

    /**
     * The article a comment belongs to: the one the old row points at (`postId`), else the one with its address
     * (`postSlug`, which the old table kept even when the article was gone).
     *
     * @param  array<string, array<string, mixed>>  $posts
     */
    private function post(ImportContext $context, array $row, array $posts): ?StorefrontBlogPost
    {
        $known = filled($row['postId'] ?? null) ? $context->known('blog', (string) $row['postId']) : null;

        if ($known !== null) {
            return StorefrontBlogPost::query()->withTrashed()->find($known->record_id);
        }

        $slug = filled($row['postSlug'] ?? null) ? StorefrontBlogPost::normalizeSlug((string) $row['postSlug']) : null;

        return $slug !== null ? StorefrontBlogPost::query()->withTrashed()->where('slug', Str::limit($slug, 200, ''))->first() : null;
    }
}
