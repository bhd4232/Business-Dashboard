<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What visitors do with the website's blog (Noor Solar move: the website's blog engagement): the counters of a post,
 * its comments, a like on a comment, and the newsletter. Every call goes through the website's server with the company
 * key, and the visitor's address comes as `client_ip` so the limits count per visitor. Only published posts that are live
 * take part; the e-mail address of a commenter or subscriber is kept for staff and never sent back.
 */
class StorefrontBlogEngagementController extends Controller
{
    /** One post, its counters and the comments staff have not hidden (newest first; a reply carries its parent's id). */
    public function show(string $slug): JsonResponse
    {
        $post = $this->post($slug);

        if ($post === null) {
            return $this->missing();
        }

        $comments = $post->comments()->shown()->latest('id')->get();

        return response()->json(['data' => [
            'likes_count' => (int) $post->likes_count,
            'views_count' => (int) $post->views_count,
            'comments_count' => $comments->count(),
            'comments' => $comments->map(fn (StorefrontBlogComment $comment): array => $this->commentData($comment))->values()->all(),
        ]]);
    }

    /** `{action: like|unlike}`: one more, or one fewer (never below 0). */
    public function like(Request $request, string $slug): JsonResponse
    {
        $post = $this->post($slug);

        if ($post === null) {
            return $this->missing();
        }

        $action = $request->input('action') === 'unlike' ? 'unlike' : 'like';

        // One query on the counter, so two visitors at the same moment both count.
        $action === 'like'
            ? StorefrontBlogPost::query()->whereKey($post->getKey())->increment('likes_count')
            : StorefrontBlogPost::query()->whereKey($post->getKey())->where('likes_count', '>', 0)->decrement('likes_count');

        return response()->json(['data' => ['likes_count' => (int) $post->newQuery()->whereKey($post->getKey())->value('likes_count')]]);
    }

    public function view(string $slug): JsonResponse
    {
        $post = $this->post($slug);

        if ($post === null) {
            return $this->missing();
        }

        StorefrontBlogPost::query()->whereKey($post->getKey())->increment('views_count');

        return response()->json(['data' => ['views_count' => (int) $post->newQuery()->whereKey($post->getKey())->value('views_count')]]);
    }

    public function comment(Request $request, string $slug): JsonResponse
    {
        $post = $this->post($slug);

        if ($post === null) {
            return $this->missing();
        }

        $data = $request->validate([
            'author_name' => ['required', 'string', 'min:2', 'max:80'],
            'author_email' => ['nullable', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:100'],
            'content' => ['required', 'string', 'min:3', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $parentId = null;

        if (filled($data['parent_id'] ?? null)) {
            // A reply answers a comment of the same post that is shown.
            $parentId = $post->comments()->shown()->whereKey((int) $data['parent_id'])->value('id');

            if ($parentId === null) {
                return response()->json(['ok' => false, 'error' => 'parent_not_found'], 422);
            }
        }

        $comment = StorefrontBlogComment::query()->create([
            'storefront_blog_post_id' => $post->getKey(),
            'parent_id' => $parentId,
            'author_name' => trim($data['author_name']),
            'author_email' => filled($data['author_email'] ?? null) ? Str::lower(trim($data['author_email'])) : null,
            'company_name' => filled($data['company'] ?? null) ? trim($data['company']) : null,
            'content' => trim($data['content']),
            'status' => StorefrontBlogComment::STATUS_APPROVED,
        ]);

        return response()->json(['data' => $this->commentData($comment)], 201);
    }

    /** `{action: like|unlike}` on a comment that is shown. */
    public function likeComment(Request $request, int $comment): JsonResponse
    {
        $row = StorefrontBlogComment::query()->shown()->whereKey($comment)
            ->whereHas('post', fn ($query) => $query->live())
            ->first();

        if ($row === null) {
            return response()->json(['ok' => false, 'error' => 'comment_not_found'], 404);
        }

        $request->input('action') === 'unlike'
            ? StorefrontBlogComment::query()->whereKey($row->getKey())->where('likes_count', '>', 0)->decrement('likes_count')
            : StorefrontBlogComment::query()->whereKey($row->getKey())->increment('likes_count');

        return response()->json(['data' => ['likes_count' => (int) StorefrontBlogComment::query()->whereKey($row->getKey())->value('likes_count')]]);
    }

    /** The blog's newsletter: `{email, locale: en|bn}`. Subscribing again is fine; it also brings back someone staff had unsubscribed. */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'locale' => ['nullable', 'in:en,bn'],
        ]);

        $email = Str::lower(trim($data['email']));

        $existing = StorefrontBlogSubscriber::query()->where('email', $email)->first();

        if ($existing !== null) {
            if (! $existing->isSubscribed()) {
                $existing->forceFill(['unsubscribed_at' => null, 'locale' => $data['locale'] ?? $existing->locale])->save();

                return response()->json(['data' => ['already_subscribed' => false]]);
            }

            return response()->json(['data' => ['already_subscribed' => true]]);
        }

        try {
            DB::transaction(fn () => StorefrontBlogSubscriber::query()->create(['email' => $email, 'locale' => $data['locale'] ?? 'en']));
        } catch (UniqueConstraintViolationException) {
            return response()->json(['data' => ['already_subscribed' => true]]);
        }

        return response()->json(['data' => ['already_subscribed' => false]], 201);
    }

    protected function post(string $slug): ?StorefrontBlogPost
    {
        return StorefrontBlogPost::query()->live()->where('slug', $slug)->first();
    }

    protected function missing(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'post_not_found'], 404);
    }

    /** @return array<string, mixed> */
    protected function commentData(StorefrontBlogComment $comment): array
    {
        return [
            'id' => $comment->getKey(),
            'author_name' => $comment->author_name,
            'company' => $comment->company_name,
            'content' => $comment->content,
            'likes_count' => (int) $comment->likes_count,
            'parent_id' => $comment->parent_id,
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }
}
