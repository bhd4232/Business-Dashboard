<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Str;

/**
 * The website's blog comments and replies, with their likes, and the likes and views of each article (step 1b import).
 * Runs after `blog`.
 *
 * - A comment goes under the ERP post the old article became, else the post with the same address (the daily workflow
 *   published most articles straight into the ERP). A comment whose article is not here is left out and listed.
 * - The status keeps its name (approved / pending / hidden); a reply goes under the reply's parent, which comes first.
 * - The old likes and views of an article are ADDED once to the ERP post's own counts: the website counts into the ERP
 *   since step 1c, so the ERP may already hold newer likes and views.
 */
class BlogCommentImporter extends Importer
{
    use ReadsOldRows;

    private const COUNTER = 'blog_counter';

    public function entity(): string
    {
        return 'blog_comment';
    }

    public function run(ImportContext $context): void
    {
        $posts = collect($context->export->rows('BlogPost'))->keyBy(fn (array $row): string => (string) ($row['id'] ?? ''));
        $this->counters($context, $posts->all());

        $rows = $context->export->rows('BlogComment');
        // Oldest first: a reply is always newer than the comment it answers.
        usort($rows, fn (array $a, array $b): int => strcmp((string) ($a['createdAt'] ?? ''), (string) ($b['createdAt'] ?? '')));
        $missing = [];

        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            $content = $this->text($row['content'] ?? null);

            if ($id === '' || $content === null) {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $slug = (string) ($row['postSlug'] ?? ($posts[(string) ($row['postId'] ?? '')]['slug'] ?? ''));
            $postId = $this->postId($context, $row['postId'] ?? null, $slug);

            if ($postId === null) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);
                $missing[$slug !== '' ? $slug : '?'] = true;

                continue;
            }

            $parentId = null;

            if (filled($row['parentId'] ?? null)) {
                $parentId = $this->knownId($context, $this->entity(), $row['parentId']);

                if ($parentId === null) {
                    $context->report->count($this->entity(), ImportReport::SKIPPED);
                    $context->report->note($this->entity(), __('Reply :id was left out: the comment it answers was not imported.', ['id' => $id]));

                    continue;
                }
            }

            $this->create($context, $id, function () use ($row, $content, $postId, $parentId): StorefrontBlogComment {
                $status = strtolower(trim((string) ($row['status'] ?? 'APPROVED')));
                $comment = new StorefrontBlogComment([
                    'storefront_blog_post_id' => $postId,
                    'parent_id' => $parentId,
                    'author_name' => Str::limit(trim((string) ($row['authorName'] ?? '')) ?: 'Visitor', 80, ''),
                    'author_email' => $this->text($row['authorEmail'] ?? null, 190),
                    'company_name' => $this->text($row['company'] ?? null, 100),
                    'content' => $content,
                    'status' => array_key_exists($status, StorefrontBlogComment::STATUSES) ? $status : StorefrontBlogComment::STATUS_PENDING,
                ]);
                $comment->likes_count = max(0, (int) ($row['likesCount'] ?? 0));
                $comment->created_at = $this->date($row['createdAt'] ?? null) ?? now();
                $comment->updated_at = $comment->created_at;
                $comment->save();

                return $comment;
            });
        }

        if ($missing !== []) {
            $context->report->note($this->entity(), __('Comments on these articles were left out, because the article is not in the ERP: :list', ['list' => implode(', ', array_keys($missing))]));
        }
    }

    /**
     * Adds each old article's likes and views to its ERP post, once.
     *
     * @param  array<string, array<string, mixed>>  $posts
     */
    private function counters(ImportContext $context, array $posts): void
    {
        foreach ($posts as $id => $row) {
            $likes = max(0, (int) ($row['likesCount'] ?? 0));
            $views = max(0, (int) ($row['viewsCount'] ?? 0));

            if ($id === '' || ($likes === 0 && $views === 0)) {
                continue;
            }

            if ($context->known(self::COUNTER, $id) !== null) {
                $context->report->count(self::COUNTER, ImportReport::EXISTING);

                continue;
            }

            $postId = $this->postId($context, $id, (string) ($row['slug'] ?? ''));
            $post = $postId !== null ? StorefrontBlogPost::query()->withTrashed()->find($postId) : null;

            if ($post === null) {
                $context->report->count(self::COUNTER, ImportReport::SKIPPED);

                continue;
            }

            StorefrontBlogPost::query()->withTrashed()->whereKey($post->getKey())->update([
                'likes_count' => (int) $post->likes_count + $likes,
                'views_count' => (int) $post->views_count + $views,
            ]);
            $context->remember(self::COUNTER, $id, $post);
            $context->report->count(self::COUNTER, ImportReport::CREATED);
        }
    }

    /** The ERP post an old article became, else the post with its address (Trash counts). */
    private function postId(ImportContext $context, mixed $oldId, string $slug): ?int
    {
        $known = $this->knownId($context, 'blog', $oldId);

        if ($known !== null) {
            return $known;
        }

        if (trim($slug) === '') {
            return null;
        }

        return StorefrontBlogPost::query()->withTrashed()->where('slug', StorefrontBlogPost::normalizeSlug($slug))->value('id');
    }
}
