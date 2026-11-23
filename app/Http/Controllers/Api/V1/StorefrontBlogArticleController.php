<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StorefrontBlogPost;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `POST /api/v1/blog/articles` (Noor Solar move, step 5c): publishes one article, the way the website's daily article
 * automation did. A GitHub workflow posts each file of `articles/queue/` here with a "Blog publishing" API key (a key
 * of its own: it opens nothing else, and the website's key cannot publish).
 *
 * The body is the article file as it already is, with the same camel-case names and the same limits, so the files and
 * the generator that writes them need no change: `slug`, `title`, `titleBn`, `excerpt`, `excerptBn`, `content`,
 * `contentBn` (Markdown) and the optional `coverImage` (a web address), `tags`, `tagsBn`, `metaTitle`, `metaTitleBn`,
 * `metaDescription`, `metaDescriptionBn`, `authorName`. The article is published at once; a slug that exists (even one in
 * Trash) is a 409 and nothing is changed, which the workflow reads as "already published, skip".
 */
class StorefrontBlogArticleController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'min:10', 'max:120'],
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'titleBn' => ['required', 'string', 'min:3', 'max:200'],
            'excerpt' => ['required', 'string', 'min:50', 'max:400'],
            'excerptBn' => ['required', 'string', 'min:50', 'max:400'],
            'content' => ['required', 'string', 'min:2000'],
            'contentBn' => ['required', 'string', 'min:2000'],
            'coverImage' => ['nullable', 'url:http,https', 'max:500'],
            'tags' => ['nullable', 'string', 'max:200'],
            'tagsBn' => ['nullable', 'string', 'max:200'],
            'metaTitle' => ['nullable', 'string', 'max:200'],
            'metaTitleBn' => ['nullable', 'string', 'max:200'],
            'metaDescription' => ['nullable', 'string', 'max:300'],
            'metaDescriptionBn' => ['nullable', 'string', 'max:300'],
            'authorName' => ['nullable', 'string', 'max:100'],
        ]);

        if (StorefrontBlogPost::query()->withTrashed()->where('slug', $data['slug'])->exists()) {
            return $this->taken($data['slug']);
        }

        try {
            $post = StorefrontBlogPost::query()->create([
                'title' => $data['title'],
                'slug' => $data['slug'],
                'excerpt' => $data['excerpt'],
                'content' => $data['content'],
                'cover_image' => $data['coverImage'] ?? null,
                'tags' => $data['tags'] ?? null,
                'author_name' => $data['authorName'] ?? null,
                'meta_title' => $data['metaTitle'] ?? null,
                'meta_description' => $data['metaDescription'] ?? null,
                'translations' => array_filter([
                    'title' => ['bn' => $data['titleBn']],
                    'excerpt' => ['bn' => $data['excerptBn']],
                    'content' => ['bn' => $data['contentBn']],
                    'tags' => filled($data['tagsBn'] ?? null) ? ['bn' => $data['tagsBn']] : null,
                    'meta_title' => filled($data['metaTitleBn'] ?? null) ? ['bn' => $data['metaTitleBn']] : null,
                    'meta_description' => filled($data['metaDescriptionBn'] ?? null) ? ['bn' => $data['metaDescriptionBn']] : null,
                ]),
                'is_published' => true,
                'published_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two posts of the same slug arrived at the same moment: the other one won.
            return $this->taken($data['slug']);
        }

        return response()->json(['ok' => true, 'id' => $post->getKey(), 'slug' => $post->slug], 201);
    }

    protected function taken(string $slug): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'slug_taken', 'slug' => $slug], 409);
    }
}
