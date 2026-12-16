<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontCertification;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPartner;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontStat;
use App\Models\StorefrontTeamMember;
use App\Models\StorefrontTestimonial;
use App\Services\CompanyContext;
use App\Support\StorefrontApi\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * The website's content lists (Noor Solar move, steps 5a and 5b): testimonials, FAQ, statistics, certificates, partners
 * and projects, each one `{ "data": [...] }` in the owner's order, only what is switched on, and every text in the
 * request's language (`?lang=bn|en`, falling back to the text as entered). A project is also opened by its slug.
 * Same key, same company scope and same "Next.js site enabled" gate as the rest of /api/v1/storefront/*.
 */
class StorefrontContentController extends Controller
{
    public function __construct(protected CompanyContext $context) {}

    public function testimonials(): JsonResponse
    {
        $company = $this->context->company();

        return $this->list(StorefrontTestimonial::query()->active()->inWebsiteOrder()->get()
            ->map(fn (StorefrontTestimonial $row): array => [
                'id' => $row->getKey(),
                'quote' => $row->translated('quote'),
                'author_name' => $row->translated('author_name'),
                'author_role' => $row->translated('author_role'),
                'company' => $row->translated('author_company'),
                'photo_url' => Media::url($row->photo, $company),
                // Tasneem move, step 2a: 1–5 stars, or null for a quote with no rating.
                'rating' => $row->rating !== null ? (int) $row->rating : null,
                // Tasneem move, step 2c: the date the website shows on a review card.
                'created_at' => $row->created_at?->toIso8601String(),
            ]));
    }

    public function faqs(): JsonResponse
    {
        return $this->list(StorefrontFaq::query()->active()->inWebsiteOrder()->get()
            ->map(fn (StorefrontFaq $row): array => [
                'id' => $row->getKey(),
                'question' => $row->translated('question'),
                'answer' => $row->translated('answer'),
            ]));
    }

    public function stats(): JsonResponse
    {
        return $this->list(StorefrontStat::query()->active()->inWebsiteOrder()->get()
            ->map(fn (StorefrontStat $row): array => [
                'id' => $row->getKey(),
                'label' => $row->translated('label'),
                'value' => $this->number($row->value),
                'prefix' => $row->prefix,
                'suffix' => $row->suffix,
                'description' => $row->translated('description'),
            ]));
    }

    public function certifications(): JsonResponse
    {
        $company = $this->context->company();

        return $this->list(StorefrontCertification::query()->active()->inWebsiteOrder()->get()
            ->map(fn (StorefrontCertification $row): array => [
                'id' => $row->getKey(),
                'name' => $row->translated('name'),
                'issuer' => $row->translated('issuer'),
                'description' => $row->translated('description'),
                'image_url' => Media::url($row->image, $company),
            ]));
    }

    public function partners(): JsonResponse
    {
        $company = $this->context->company();

        return $this->list(StorefrontPartner::query()->active()->inWebsiteOrder()->get()
            ->map(fn (StorefrontPartner $row): array => [
                'id' => $row->getKey(),
                'name' => $row->name,
                'logo_url' => Media::url($row->logo, $company),
                'url' => $this->webLink($row->url),
            ]));
    }

    public function projects(): JsonResponse
    {
        $company = $this->context->company();

        return $this->list(StorefrontProject::query()->active()->inWebsiteOrder()->with('category')->get()
            ->map(fn (StorefrontProject $row): array => $this->projectPayload($row, $company)));
    }

    public function project(string $slug): JsonResponse
    {
        $row = StorefrontProject::query()->active()->where('slug', $slug)->first();

        if (! $row) {
            return response()->json(['ok' => false, 'error' => 'project_not_found'], 404);
        }

        return response()->json(['data' => $this->projectPayload($row, $this->context->company())]);
    }

    /**
     * The management team (Tasneem move, step 2a). A person whose name is not confirmed yet comes with `name` null.
     */
    public function team(): JsonResponse
    {
        $company = $this->context->company();

        return $this->list(StorefrontTeamMember::query()->active()->inWebsiteOrder()->get()
            ->map(fn (StorefrontTeamMember $row): array => [
                'id' => $row->getKey(),
                'name' => $this->blankToNull($row->translated('name')),
                'role' => $row->translated('role'),
                'bio' => $this->blankToNull($row->translated('bio')),
                'photo_url' => Media::url($row->photo, $company),
                'profile_url' => $this->pathOrLink($row->profile_url),
            ]));
    }

    /**
     * The active address redirects of the website (Tasneem move, step 2a), for its middleware: `status` is 308 for a
     * permanent one and 307 for a temporary one (the codes that keep the request method; a website that wants 301/302
     * uses `permanent`). Not translated, and the same in both languages.
     */
    public function redirects(): JsonResponse
    {
        return $this->list(StorefrontRedirect::query()->active()->orderBy('source')->get()
            ->filter(fn (StorefrontRedirect $row): bool => StorefrontRedirect::isValidDestination($row->destination))
            ->map(fn (StorefrontRedirect $row): array => [
                'source' => $row->source,
                'destination' => $row->destination,
                'permanent' => (bool) $row->is_permanent,
                'status' => $row->is_permanent ? 308 : 307,
                'updated_at' => $row->updated_at?->toIso8601String(),
            ]));
    }

    /** Verified customer reviews (case studies, Tasneem move, step 2a): the approved ones, as cards. */
    public function caseStudies(): JsonResponse
    {
        $company = $this->context->company();

        return $this->list(StorefrontCaseStudy::query()->approved()->inWebsiteOrder()->get()
            ->map(fn (StorefrontCaseStudy $row): array => $this->caseStudyCard($row, $company)));
    }

    public function caseStudy(string $slug): JsonResponse
    {
        $row = StorefrontCaseStudy::query()->approved()->where('slug', $slug)->first();

        if (! $row) {
            return response()->json(['ok' => false, 'error' => 'case_study_not_found'], 404);
        }

        $company = $this->context->company();

        return response()->json(['data' => $this->caseStudyCard($row, $company) + [
            'summary' => $this->blankToNull($row->translated('summary')),
            'story' => $this->blankToNull($row->translated('story')),
            'gallery' => collect($row->gallery ?? [])
                ->map(fn (array $item): ?array => ($url = Media::url($item['path'] ?? null, $company)) === null ? null : [
                    'url' => $url,
                    'caption' => $item['caption'] ?? null,
                    'tag' => $item['tag'] ?? null,
                ])
                ->filter()
                ->values()
                ->all(),
            'video' => $this->caseStudyVideo($row, $company),
        ]]);
    }

    /** @return array<string, mixed> */
    protected function caseStudyCard(StorefrontCaseStudy $row, Company $company): array
    {
        return [
            'id' => $row->getKey(),
            'slug' => $row->slug,
            'name' => $row->translated('name'),
            'role' => $this->blankToNull($row->translated('role')),
            'company' => $this->blankToNull($row->translated('customer_company')),
            'location' => $this->blankToNull($row->translated('location')),
            'district' => $this->blankToNull($row->district),
            'machine_model' => $this->blankToNull($row->translated('machine_model')),
            'rating' => (int) $row->rating,
            'headline' => $this->blankToNull($row->translated('headline')),
            'excerpt' => $this->blankToNull($row->translated('excerpt')),
            'person_image_url' => Media::url($row->person_image, $company),
            'has_video' => $this->caseStudyVideo($row, $company) !== null,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }

    /** @return array{type: string, url: string, title: ?string, thumbnail_url: ?string}|null */
    protected function caseStudyVideo(StorefrontCaseStudy $row, Company $company): ?array
    {
        $url = match ($row->video_type) {
            StorefrontCaseStudy::VIDEO_DIRECT => Media::url($row->video_path, $company) ?? $this->webLink($row->video_url),
            StorefrontCaseStudy::VIDEO_YOUTUBE, StorefrontCaseStudy::VIDEO_DRIVE => $this->webLink($row->video_url),
            default => null,
        };

        return $url === null ? null : [
            'type' => (string) $row->video_type,
            'url' => $url,
            'title' => $this->blankToNull($row->video_title),
            'thumbnail_url' => Media::url($row->video_thumbnail, $company),
        ];
    }

    protected function blankToNull(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    /** A path on the website ("/founder") or an http(s) link; anything else is dropped. */
    protected function pathOrLink(?string $value): ?string
    {
        $value = trim((string) $value);

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return $value;
        }

        return $this->webLink($value);
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    protected function list($rows): JsonResponse
    {
        return response()->json(['data' => $rows->values()->all()]);
    }

    /** @return array<string, mixed> */
    protected function projectPayload(StorefrontProject $row, Company $company): array
    {
        return [
            'id' => $row->getKey(),
            'slug' => $row->slug,
            'title' => $row->translated('title'),
            'client_name' => $row->translated('client_name'),
            'location' => $row->translated('location'),
            'project_type' => $row->translated('project_type'),
            'products_supplied' => $row->translated('products_supplied'),
            'capacity' => $row->translated('capacity'),
            'completion_date' => $row->completion_date,
            'summary' => $row->translated('summary'),
            'image_url' => Media::url($row->image, $company),
            // Tasneem move, step 2a: a gallery item is a picture or a video; a file uploaded here wins over a link.
            'media_type' => $row->media_type ?: StorefrontProject::MEDIA_IMAGE,
            'video_url' => $row->isVideo() ? (Media::url($row->video_path, $company) ?? $this->webLink($row->video_url)) : null,
            'thumbnail_url' => $row->isVideo() ? Media::url($row->thumbnail, $company) : null,
            'category' => $row->category && $row->category->is_active ? [
                'id' => $row->category->getKey(),
                'slug' => $row->category->slug,
                'name' => $row->category->translated('name'),
            ] : null,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }

    /** 250.00 is sent as 250, 12.50 as 12.5: the number the owner typed, not a string. */
    protected function number(mixed $value): int|float
    {
        $number = (float) $value;

        return floor($number) === $number && abs($number) < PHP_INT_MAX ? (int) $number : $number;
    }

    /** Only an http(s) link leaves the ERP; anything else a writer other than the form may have stored is dropped. */
    protected function webLink(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }
}
