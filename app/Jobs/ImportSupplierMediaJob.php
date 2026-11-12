<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVideo;
use App\Models\SupplierImportMedia;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\SupplierImportService;
use App\Support\CompanyMedia;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Downloads a captured supplier page's images/videos into the product's
 * company media area. Videos are compressed with FFmpeg when it is
 * installed; otherwise the original file is kept.
 */
class ImportSupplierMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    /** @param list<string> $images @param list<string> $videos @param list<int> $imageUploads @param list<int> $videoUploads */
    public function __construct(
        public int $productId,
        public int $companyId,
        public array $images = [],
        public array $videos = [],
        public array $imageUploads = [],
        public array $videoUploads = [],
    ) {}

    public function handle(CompanyContext $context): void
    {
        $company = Company::query()->find($this->companyId);

        if (! $company) {
            return;
        }

        $context->set($company);

        try {
            $product = Product::query()->withoutGlobalScopes()->find($this->productId);

            if (! $product) {
                return;
            }

            $this->importImages($product, $company);
            $this->importVideos($product, $company);
        } finally {
            $context->clear();
        }
    }

    protected function importImages(Product $product, Company $company): void
    {
        $paths = [];
        $handled = [];
        $directory = app(CompanyStorageService::class)->publicDirectory($company, 'products');
        $disk = CompanyMedia::publicDiskName();

        // The extension's own uploads win over the CDN: they came from the
        // owner's browser, which the marketplace usually does not block.
        foreach ($this->uploads($this->imageUploads, SupplierImportMedia::KIND_IMAGE)->take(12) as $media) {
            $body = $this->uploadBody($media);

            if ($body === null || strlen($body) > 10 * 1024 * 1024) {
                continue;
            }

            $extension = $this->imageExtension($media->mime_type);
            $path = $directory.'/'.Str::random(20).'.'.$extension;

            if (! Storage::disk($disk)->put($path, $body)) {
                continue;
            }

            $paths[] = $path;
            $handled[] = $media->original_url;
            $this->forgetUpload($media);
        }

        foreach (array_slice(array_values(array_unique($this->images)), 0, 12) as $url) {
            if (in_array($url, $handled, true) || ! $this->allowed($url)) {
                continue;
            }

            $response = rescue(fn () => Http::withHeaders($this->headers())->withoutRedirecting()->timeout(25)->get($this->normalize($url)), null, false);

            if (! $response || ! $response->successful() || strlen($response->body()) > 10 * 1024 * 1024) {
                continue;
            }

            $extension = $this->imageExtension($response->header('Content-Type'));

            $path = $directory.'/'.Str::random(20).'.'.$extension;

            if (! Storage::disk($disk)->put($path, $response->body())) {
                continue;
            }

            $paths[] = $path;
        }

        if ($paths === []) {
            return;
        }

        $product->forceFill([
            'image' => $product->image ?: $paths[0],
            'gallery_images' => array_values(array_unique([...($product->gallery_images ?? []), ...$paths])),
        ])->saveQuietly();
    }

    protected function importVideos(Product $product, Company $company): void
    {
        $saved = 0;
        $handled = [];

        foreach ($this->uploads($this->videoUploads, SupplierImportMedia::KIND_VIDEO)->take(5) as $media) {
            $path = $this->storeUploadedVideo($media, $company);

            if (! $path) {
                continue;
            }

            ProductVideo::query()->create([
                'company_id' => $product->company_id,
                'product_id' => $product->getKey(),
                'path' => $path,
                'sort_order' => $saved,
            ]);

            $handled[] = $media->original_url;
            $this->forgetUpload($media);
            $saved++;
        }

        foreach (array_slice(array_values(array_unique($this->videos)), 0, 5) as $url) {
            if (in_array($url, $handled, true) || ! $this->allowed($url)) {
                continue;
            }

            $response = rescue(fn () => Http::withHeaders($this->headers())->withoutRedirecting()->timeout(60)->get($this->normalize($url)), null, false);

            if (! $response || ! $response->successful() || strlen($response->body()) > 120 * 1024 * 1024) {
                continue;
            }

            $path = $this->storeVideo($response->body(), $company);

            if (! $path) {
                continue;
            }

            ProductVideo::query()->create([
                'company_id' => $product->company_id,
                'product_id' => $product->getKey(),
                'path' => $path,
                'sort_order' => $saved,
            ]);

            $saved++;
        }

        if ($saved > 0) {
            $first = ProductVideo::query()
                ->where('product_id', $product->getKey())
                ->orderBy('sort_order')
                ->value('path');

            if ($first) {
                $product->forceFill(['video_path' => $first])->saveQuietly();
            }
        }
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, SupplierImportMedia>
     */
    protected function uploads(array $ids, string $kind)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return collect();
        }

        return SupplierImportMedia::query()
            ->where('company_id', $this->companyId)
            ->where('kind', $kind)
            ->whereIn('id', $ids)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    protected function uploadBody(SupplierImportMedia $media): ?string
    {
        try {
            $body = Storage::disk(app(CompanyStorageService::class)->privateDiskName())->get($media->path);

            return is_string($body) && $body !== '' ? $body : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function forgetUpload(SupplierImportMedia $media): void
    {
        try {
            Storage::disk(app(CompanyStorageService::class)->privateDiskName())->delete($media->path);
        } catch (Throwable) {
            // Keep the database row clean even if the file was already gone.
        }

        $media->delete();
    }

    protected function storeVideo(string $body, Company $company): ?string
    {
        $directory = app(CompanyStorageService::class)->publicDirectory($company, 'products');
        $disk = CompanyMedia::publicDiskName();
        $temp = storage_path('app/private/supplier-import/'.Str::random(20).'.mp4');
        @mkdir(dirname($temp), 0755, true);
        file_put_contents($temp, $body);

        $compressed = $this->compress($temp);
        $final = $compressed ?: $temp;
        $path = $directory.'/'.Str::random(20).'.mp4';
        $stored = Storage::disk($disk)->put($path, (string) file_get_contents($final));

        @unlink($temp);
        @unlink($compressed);

        return $stored ? $path : null;
    }

    /**
     * Stream a browser-uploaded video instead of loading up to 120 MB into
     * PHP memory; the web upload limit is raised only for this API route.
     */
    protected function storeUploadedVideo(SupplierImportMedia $media, Company $company): ?string
    {
        $privateDisk = app(CompanyStorageService::class)->privateDiskName();

        try {
            $source = Storage::disk($privateDisk)->readStream($media->path);
        } catch (Throwable) {
            return null;
        }

        if (! is_resource($source)) {
            return null;
        }

        $temp = storage_path('app/private/supplier-import/'.Str::random(20).'.mp4');
        @mkdir(dirname($temp), 0755, true);
        $destination = fopen($temp, 'wb');

        if (! is_resource($destination)) {
            fclose($source);

            return null;
        }

        stream_copy_to_stream($source, $destination);
        fclose($source);
        fclose($destination);

        if (! is_file($temp) || filesize($temp) === 0 || filesize($temp) > 120 * 1024 * 1024) {
            @unlink($temp);

            return null;
        }

        $compressed = $this->compress($temp);
        $final = $compressed ?: $temp;
        $path = app(CompanyStorageService::class)->publicDirectory($company, 'products').'/'.Str::random(20).'.mp4';
        $stream = fopen($final, 'rb');
        $stored = is_resource($stream) && Storage::disk(CompanyMedia::publicDiskName())->writeStream($path, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        @unlink($temp);
        @unlink($compressed);

        return $stored ? $path : null;
    }

    protected function imageExtension(?string $mime): string
    {
        $mime = strtolower((string) $mime);

        return match (true) {
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'avif') => 'avif',
            str_contains($mime, 'gif') => 'gif',
            default => 'jpg',
        };
    }

    protected function compress(string $input): ?string
    {
        try {
            if (! Process::run(['ffmpeg', '-version'])->successful()) {
                return null;
            }

            $output = $input.'-compressed.mp4';
            $result = Process::timeout(240)->run([
                'ffmpeg', '-y', '-i', $input,
                '-vf', "scale='min(1280,iw)':-2",
                '-c:v', 'libx264', '-crf', '28', '-preset', 'veryfast',
                '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart',
                $output,
            ]);

            return $result->successful() && is_file($output) && filesize($output) > 0 ? $output : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, string> */
    protected function headers(): array
    {
        return [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
            'Referer' => 'https://www.alibaba.com/',
            'Accept' => 'image/avif,image/webp,image/apng,video/*,*/*;q=0.8',
        ];
    }

    protected function normalize(string $url): string
    {
        return str_starts_with($url, '//') ? 'https:'.$url : $url;
    }

    protected function allowed(string $url): bool
    {
        return app(SupplierImportService::class)->isAllowedMediaUrl($this->normalize($url));
    }
}
