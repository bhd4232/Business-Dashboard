<?php

namespace App\Services\Ai;

use App\Jobs\GenerateImageJob;
use App\Models\Company;
use App\Models\GeneratedImage;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ImageGeneration\ImageGovernanceService;
use App\Services\ImageGeneration\ImageProviderResolver;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use Illuminate\Support\Str;

/**
 * Queues one AI picture of a product (from its photo when it has one, from its name and description when not) with
 * the same monthly allowance, budget and review rules as the Image Generation page. Nothing is attached to the
 * product: a person does that from the Image Library.
 */
class ProductImageDrafter
{
    public function __construct(
        protected ImageProviderSettingsService $providers,
        protected ImageProviderResolver $resolver,
        protected ImageGovernanceService $governance,
    ) {}

    /** What stands in the way, in words for the person, or null when a picture can be made. */
    public function problem(Company $company, ?User $user): ?string
    {
        if ($this->profileFor($company, GeneratedImage::OPERATION_GENERATE) === null) {
            return __('No configured provider can do that. A super admin can add a supporting provider on Settings → Integrations → Image Providers.');
        }

        return $user !== null && $this->governance->wouldExceedCap($company, $user, 1)
            ? __('You have used your monthly image allowance for this company. It resets on the 1st.')
            : null;
    }

    /**
     * Queues one picture of the product, or returns null when no provider fits or the allowance is used up.
     * A picture made without a person (the nightly run) has no owner and always waits for review.
     */
    public function queue(Company $company, Product $product, ?User $user): ?GeneratedImage
    {
        $photo = filled($product->image) ? (string) $product->image : null;
        $profile = $photo === null ? null : $this->profileFor($company, GeneratedImage::OPERATION_IMAGE_TO_IMAGE);
        $operation = $profile === null ? GeneratedImage::OPERATION_GENERATE : GeneratedImage::OPERATION_IMAGE_TO_IMAGE;
        $profile ??= $this->profileFor($company, GeneratedImage::OPERATION_GENERATE);

        if ($profile === null) {
            return null;
        }

        $reviewStatus = $user === null || $this->governance->roleRequiresReview($company, $user->effectiveRole())
            ? GeneratedImage::REVIEW_PENDING
            : GeneratedImage::REVIEW_NOT_REQUIRED;

        $record = $this->governance->createWithinCap($company, $user, 1, fn (): GeneratedImage => GeneratedImage::query()->create([
            'company_id' => $company->getKey(),
            'user_id' => $user?->getKey(),
            'tool' => GeneratedImage::TOOL_IMAGE_GENERATION,
            'context' => 'product_photo',
            'operation' => $operation,
            'prompt' => $this->prompt($product, $operation),
            'reference_image_path' => $operation === GeneratedImage::OPERATION_IMAGE_TO_IMAGE ? $photo : null,
            'provider_profile_id' => $profile['id'],
            'provider_label' => $profile['label'],
            'api_format' => $profile['api_format'],
            'model' => $profile['model'],
            'aspect_ratio' => GeneratedImage::DEFAULT_ASPECT_RATIO,
            'variations_requested' => 1,
            'for_product_id' => $product->getKey(),
            'review_status' => $reviewStatus,
            'status' => GeneratedImage::STATUS_QUEUED,
        ]));

        if ($record === null) {
            return null;
        }

        app(AuditLogService::class)->record('ai_image.generated', $record, null, [
            'prompt' => $record->prompt,
            'context' => 'product_photo',
            'provider' => $profile['label'],
            'model' => $profile['model'],
            'variations' => 1,
            'review_status' => $reviewStatus,
            'for_product_id' => $product->getKey(),
        ]);

        // A product photo is kept close to the original; a picture from words alone has nothing to stay close to.
        GenerateImageJob::dispatch($record->getKey(), $operation === GeneratedImage::OPERATION_IMAGE_TO_IMAGE ? 0.35 : null);

        return $record;
    }

    /** @return array<string, mixed>|null the company's default provider when it can do this, else the first that can */
    public function profileFor(Company $company, string $operation): ?array
    {
        $profiles = collect($this->providers->list($company))
            ->filter(fn (array $profile): bool => $this->providers->isConfigured($profile)
                && ($operation === GeneratedImage::OPERATION_GENERATE || $this->resolver->profileSupports($profile, $operation)));

        return $profiles->firstWhere('is_default', true) ?? $profiles->first();
    }

    private function prompt(Product $product, string $operation): string
    {
        if ($operation === GeneratedImage::OPERATION_IMAGE_TO_IMAGE) {
            return "A clean, well-lit product photo of this exact product ({$product->name}) on a plain light background. Keep its shape, colours, logos and printed text exactly as they are. Add no text or watermark.";
        }

        $description = strip_tags(html_entity_decode((string) ($product->short_description ?: $product->description), ENT_QUOTES | ENT_HTML5));
        $description = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $description)), 400);

        return "A clean, well-lit product photo of {$product->name}".($description === '' ? '' : " ({$description})")
            .' on a plain light background: one item, centred. Add no text, logos or watermark.';
    }
}
