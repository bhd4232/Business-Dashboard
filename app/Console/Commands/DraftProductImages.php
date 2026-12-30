<?php

namespace App\Console\Commands;

use App\Filament\Pages\ImageLibrary;
use App\Models\Company;
use App\Models\GeneratedImage;
use App\Models\Product;
use App\Services\Ai\AiUsage;
use App\Services\Ai\ProductImageDrafter;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\ImageGeneration\ImageGovernanceService;
use App\Support\BanglaDigits;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * For companies that switched it on: a few draft AI pictures each night for active products with no photo at all.
 * Every picture waits for review and nothing is added to a product by itself.
 */
class DraftProductImages extends Command
{
    protected $signature = 'ai:draft-product-images';

    protected $description = 'Make draft AI pictures for products without a photo, for review (only companies that switched it on)';

    /** A product whose pictures keep failing is left alone after this many tries. */
    private const MAX_FAILED_TRIES = 3;

    public function handle(ImageGovernanceService $governance, ProductImageDrafter $drafter, CompanyContext $context, BusinessNotificationService $notifications): int
    {
        foreach (Company::query()->where('is_active', true)->get() as $company) {
            $config = $governance->all($company);

            if (! $config['draft_missing_photos']) {
                continue;
            }

            try {
                $queued = $context->within($company, fn (): int => $this->draftFor($company, $config['drafts_per_night'], $drafter));
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            if ($queued === 0) {
                continue;
            }

            $this->info("{$company->name}: {$queued} picture(s) queued.");

            $notifications->notifyCompany(
                $company,
                'ai-image-drafts',
                'ai_tools.image_generation.review',
                __('Draft product pictures'),
                BanglaDigits::localize(__(':count draft pictures are being made for products without a photo. Check each one in the Image Library before using it.', ['count' => (string) $queued])),
                [],
                rescue(fn (): string => ImageLibrary::getUrl(panel: 'admin'), rescue: null, report: false),
                __('Open Image Library'),
            );
        }

        return self::SUCCESS;
    }

    private function draftFor(Company $company, int $limit, ProductImageDrafter $drafter): int
    {
        if ($drafter->problem($company, null) !== null) {
            return 0;
        }

        $profile = $drafter->profileFor($company, GeneratedImage::OPERATION_GENERATE);
        $queued = 0;

        foreach ($this->products($company)->take($limit) as $product) {
            // The job would only fail once the month's budget is used up.
            if (! app(AiUsage::class)->allowed((int) $company->getKey(), AiUsage::IMAGE, (string) $profile['model'], null)) {
                break;
            }

            if ($drafter->queue($company, $product, null) !== null) {
                $queued++;
            }
        }

        return $queued;
    }

    /** @return Collection<int, Product> active products with no photo that have no usable draft yet */
    private function products(Company $company): Collection
    {
        $skip = GeneratedImage::query()
            ->where('company_id', $company->getKey())
            ->whereNotNull('for_product_id')
            ->get(['for_product_id', 'status'])
            ->groupBy('for_product_id')
            ->filter(fn (Collection $tries): bool => $tries->contains(fn (GeneratedImage $image): bool => $image->status !== GeneratedImage::STATUS_FAILED)
                || $tries->count() >= self::MAX_FAILED_TRIES)
            ->keys();

        return Product::query()
            ->where('company_id', $company->getKey())
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('image')->orWhere('image', ''))
            ->whereNotIn('id', $skip)
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $product): bool => blank($product->gallery_images))
            ->values();
    }
}
