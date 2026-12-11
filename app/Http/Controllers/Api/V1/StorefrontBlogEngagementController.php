<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Services\CompanyContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Blog engagement for the Next.js website (Noor Solar move, step 1b), the same calls the Noor Solar website had under
 * its own `/api/blog/...`: comments and replies, likes, views, comment likes and the newsletter subscription. Only
 * published posts of the key's company; comments are shown at once (as on the website) and staff hide them under
 * Site → Website content → Blog comments. Every limit counts per visitor (`client_ip`, which the website forwards).
 * Contract: docs/api/storefront-api.md.
 */
class StorefrontBlogEngagementController extends Controller
{
    /** The most comments one call returns (newest first). */
    public const MAX_COMMENTS = 500;

    /** Views counted per visitor and post in a minute; more are answered without counting (as on the website). */
    public const VIEWS_PER_MINUTE = 10;

    public function __construct(protected CompanyContext $context) {}

    /** `GET /blog/{slug}/engagement`: the counters and the approved comments, for the article page. */
    public function engagement(string $slug): JsonResponse
    {
        $post = $this->livePost($slug);

        if (! $post) {
            return $this->postNotFound();
        }

        $comments = $this->comments($post);

        return response()->json(['data' => [
            'likes_count' => (int) $post->likes_count,
            'views_count' => (int) $post->views_count,
            'comments_count' => count($comments),
            'comments' => $comments,
        ]]);
    }

    /** `GET /blog/{slug}/comments`: the approved comments and replies, newest first. */
    public function listComments(string $slug): JsonResponse
    {
        $post = $this->livePost($slug);

        if (! $post) {
            return $this->postNotFound();
        }

        return response()->json(['data' => $this->comments($post)]);
    }

    /** `POST /blog/{slug}/comments`: a visitor's comment, or a reply (`parent_id`) to an approved comment of the same post. */
    public function storeComment(Request $request, string $slug): JsonResponse
    {
        $post = $this->livePost($slug);

        if (! $post) {
            return $this->postNotFound();
        }

        $data = $request->validate([
            'author_name' => ['required', 'string', 'min:2', 'max:80'],
            'author_email' => ['nullable', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:100'],
            'content' => ['required', 'string', 'min:3', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $parentId = $data['parent_id'] ?? null;

        if ($parentId !== null && ! StorefrontBlogComment::query()->approved()->where('storefront_blog_post_id', $post->getKey())->whereKey($parentId)->exists()) {
            return response()->json(['ok' => false, 'error' => 'parent_not_found'], 422);
        }

        $comment = StorefrontBlogComment::query()->create([
            'storefront_blog_post_id' => $post->getKey(),
            'parent_id' => $parentId,
            'author_name' => trim($data['author_name']),
            'author_email' => filled($data['author_email'] ?? null) ? mb_strtolower(trim($data['author_email'])) : null,
            'company_name' => filled($data['company'] ?? null) ? trim($data['company']) : null,
            'content' => trim($data['content']),
            'status' => StorefrontBlogComment::STATUS_APPROVED,
            'ip_hash' => substr(hash('sha256', $this->visitor($request).'|blog-comment|'.$this->context->id()), 0, 32),
        ]);

        return response()->json(['data' => $this->comment($comment->fresh())], 201);
    }

    /** `POST /blog/{slug}/like` with `{action: "like"|"unlike"}`: the post's likes, never below 0. */
    public function like(Request $request, string $slug): JsonResponse
    {
        $post = $this->livePost($slug);

        if (! $post) {
            return $this->postNotFound();
        }

        return response()->json(['data' => [
            'likes_count' => $this->count(StorefrontBlogPost::class, $post->getKey(), 'likes_count', $this->unlike($request)),
        ]]);
    }

    /** `POST /blog/{slug}/view`: one more view. Past the limit the view is not counted and `views_count` is null. */
    public function view(Request $request, string $slug): JsonResponse
    {
        $post = $this->livePost($slug);

        if (! $post) {
            return $this->postNotFound();
        }

        $key = 'storefront-blog-view:'.$this->context->id().':'.$this->visitor($request).':'.$post->getKey();

        if (RateLimiter::tooManyAttempts($key, self::VIEWS_PER_MINUTE)) {
            return response()->json(['data' => ['views_count' => null]]);
        }

        RateLimiter::hit($key, 60);

        return response()->json(['data' => [
            'views_count' => $this->count(StorefrontBlogPost::class, $post->getKey(), 'views_count', false),
        ]]);
    }

    /** `POST /blog/comments/{comment}/like` with `{action: "like"|"unlike"}`: an approved comment of a published post. */
    public function likeComment(Request $request, int $comment): JsonResponse
    {
        $found = StorefrontBlogComment::query()
            ->approved()
            ->whereKey($comment)
            ->whereIn('storefront_blog_post_id', StorefrontBlogPost::query()->where('is_published', true)->select('id'))
            ->first();

        if (! $found) {
            return response()->json(['ok' => false, 'error' => 'comment_not_found'], 404);
        }

        return response()->json(['data' => [
            'likes_count' => $this->count(StorefrontBlogComment::class, $found->getKey(), 'likes_count', $this->unlike($request)),
        ]]);
    }

    /** `POST /blog/subscribe` with `{email, locale?}`: one row per address; subscribing twice says so. */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'locale' => ['nullable', 'in:en,bn'],
        ]);

        $email = mb_strtolower(trim($data['email']));
        $locale = $data['locale'] ?? 'en';

        $existing = StorefrontBlogSubscriber::query()->withTrashed()->where('email', $email)->first();

        if ($existing && ! $existing->trashed()) {
            return $this->subscribed(true);
        }

        if ($existing) {
            // Staff removed the address earlier; the visitor asks again, so it is back.
            $existing->restore();
            $existing->update(['locale' => $locale]);

            return $this->subscribed(false);
        }

        try {
            StorefrontBlogSubscriber::query()->create(['email' => $email, 'locale' => $locale]);
        } catch (UniqueConstraintViolationException) {
            return $this->subscribed(true);
        }

        return $this->subscribed(false);
    }

    protected function subscribed(bool $already): JsonResponse
    {
        return response()->json(['data' => ['subscribed' => true, 'already_subscribed' => $already]]);
    }

    protected function livePost(string $slug): ?StorefrontBlogPost
    {
        return StorefrontBlogPost::query()->where('is_published', true)->where('slug', $slug)->first();
    }

    protected function postNotFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'post_not_found'], 404);
    }

    /** @return list<array<string, mixed>> */
    protected function comments(StorefrontBlogPost $post): array
    {
        return StorefrontBlogComment::query()
            ->approved()
            ->where('storefront_blog_post_id', $post->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::MAX_COMMENTS)
            ->get()
            ->map(fn (StorefrontBlogComment $comment): array => $this->comment($comment))
            ->all();
    }

    /** What a visitor sees of a comment: never the author's e-mail. */
    protected function comment(StorefrontBlogComment $comment): array
    {
        return [
            'id' => $comment->getKey(),
            'parent_id' => $comment->parent_id,
            'author_name' => $comment->author_name,
            'company' => $comment->company_name,
            'content' => $comment->content,
            'likes_count' => (int) $comment->likes_count,
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }

    protected function unlike(Request $request): bool
    {
        return $request->input('action') === 'unlike';
    }

    /**
     * Adds one to (or takes one from, never below 0) a counter and returns the new value. The row is changed in the
     * database directly: a like is not an edit, so the post's "last changed" time stays and the website is not told.
     *
     * @param  class-string<StorefrontBlogPost|StorefrontBlogComment>  $model
     */
    protected function count(string $model, int $id, string $column, bool $down): int
    {
        $query = $model::query()->whereKey($id)->toBase();

        $down ? $query->where($column, '>', 0)->decrement($column) : $query->increment($column);

        return (int) $model::query()->whereKey($id)->value($column);
    }

    protected function visitor(Request $request): string
    {
        $ip = $request->input('client_ip');

        return is_string($ip) && $ip !== '' ? mb_substr($ip, 0, 64) : (string) $request->ip();
    }
}
