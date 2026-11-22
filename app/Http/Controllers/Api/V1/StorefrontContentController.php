<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StorefrontCertification;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPartner;
use App\Models\StorefrontStat;
use App\Models\StorefrontTestimonial;
use App\Services\CompanyContext;
use App\Support\StorefrontApi\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * The website's short content lists (Noor Solar move, step 5a): testimonials, FAQ, statistics, certificates and
 * partners, each one `{ "data": [...] }` in the owner's order, only what is switched on, and every text in the
 * request's language (`?lang=bn|en`, falling back to the text as entered). Same key, same company scope and same
 * "Next.js site enabled" gate as the rest of /api/v1/storefront/*.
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

    /** @param  Collection<int, array<string, mixed>>  $rows */
    protected function list($rows): JsonResponse
    {
        return response()->json(['data' => $rows->values()->all()]);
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
