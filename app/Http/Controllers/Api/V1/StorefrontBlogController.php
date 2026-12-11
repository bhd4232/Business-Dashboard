<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\StorefrontBlogPost;
use App\Services\CompanyContext;
use App\Support\StorefrontApi\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The website's blog (Noor Solar move, step 5c): `GET /blog` (a page of cards, with the tag and search the old blog
 * had) and `GET /blog/{slug}` (the article in Markdown, plus the three newest other articles). Only published posts,
 * newest first, every text in the request's language (`?lang=bn|en`, falling back to the English). Same key, company
 * scope and "Next.js site enabled" gate as the rest of /api/v1/storefront/*.
 */
class StorefrontBlogController extends Controller
{
    public const DEFAULT_PER_PAGE = 9;

    public const MAX_PER_PAGE = 50;

    public const RELATED = 3;

    /** The text columns a visitor's search looks in, in English and (inside `translations`) in Bangla. */
    private const SEARCHED = ['title', 'excerpt', 'content', 'tags'];

    public function __construct(protected CompanyContext $context) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->context->company();
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::DEFAULT_PER_PAGE)));

        $query = StorefrontBlogPost::query()->live()->withCount(self::approvedComments());

        if (($tag = $this->term($request->query('tag'))) !== null) {
            $this->matching($query, ['tags'], $tag);
        }

        if (($search = $this->term($request->query('q'))) !== null) {
            $this->matching($query, self::SEARCHED, $search);
        }

        $page = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (StorefrontBlogPost $post): array => $this->card($post, $company))->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $company = $this->context->company();
        $post = StorefrontBlogPost::query()->live()->where('slug', $slug)->first();

        if (! $post) {
            return response()->json(['ok' => false, 'error' => 'post_not_found'], 404);
        }

        $related = StorefrontBlogPost::query()->live()->withCount(self::approvedComments())->whereKeyNot($post->getKey())->limit(self::RELATED)->get();

        return response()->json([
            'data' => $this->card($post, $company) + [
                'content_markdown' => (string) $post->translated('content'),
                'meta_title' => $this->filled($post->translated('meta_title')) ?? $post->translated('title'),
                'meta_description' => $this->filled($post->translated('meta_description')) ?? $this->filled($post->translated('excerpt')),
                'updated_at' => $post->updated_at?->toIso8601String(),
            ],
            'related' => $related->map(fn (StorefrontBlogPost $other): array => $this->card($other, $company))->values()->all(),
        ]);
    }

    /** @return array<string, mixed> */
    protected function card(StorefrontBlogPost $post, Company $company): array
    {
        return [
            'id' => $post->getKey(),
            'slug' => $post->slug,
            'title' => $post->translated('title'),
            'excerpt' => $this->filled($post->translated('excerpt')),
            'cover_image_url' => Media::url($post->cover_image, $company),
            'cover_alt' => $this->filled($post->translated('cover_alt')),
            'tags' => $post->tagList(),
            'author_name' => $post->author_name,
            'published_at' => $post->published_at?->toIso8601String(),
            'reading_minutes' => $post->readingMinutes(),
            // The website lists a post's Bangla page only when there is a Bangla version (its sitemap and language switch).
            'has_bangla' => $post->translationFor('title', 'bn') !== null || $post->translationFor('content', 'bn') !== null,
            // Engagement (step 1b): the counters of the article, on the list cards too (step 1b part 2) so the website's
            // list pages show them; the comments themselves come from /blog/{slug}/comments. Approved comments only.
            'likes_count' => (int) $post->likes_count,
            'views_count' => (int) $post->views_count,
            'comments_count' => (int) ($post->approved_comments_count ?? $post->comments()->approved()->count()),
        ];
    }

    /** `withCount()` of the approved comments, as `approved_comments_count`. @return array<string, \Closure> */
    protected static function approvedComments(): array
    {
        return ['comments as approved_comments_count' => fn (Builder $query) => $query->approved()];
    }

    /** A visitor's tag or search word, trimmed and cut to a sane length; null when there is none. */
    protected function term(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, 100);
    }

    /**
     * Posts where any of $columns holds $term, in the English column or in the Bangla version of it. A visitor's `%` and
     * `_` are plain characters, not wildcards: they are escaped with `!`, an escape character both MySQL and SQLite
     * accept (a backslash is MySQL's default only).
     *
     * @param  list<string>  $columns
     */
    protected function matching(Builder $query, array $columns, string $term): void
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $grammar = $query->getQuery()->getGrammar();

        $query->where(function (Builder $inner) use ($columns, $like, $grammar): void {
            foreach ($columns as $column) {
                foreach ([$column, 'translations->'.$column.'->bn'] as $path) {
                    $inner->orWhereRaw($grammar->wrap($path)." like ? escape '!'", [$like]);
                }
            }
        });
    }

    protected function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
