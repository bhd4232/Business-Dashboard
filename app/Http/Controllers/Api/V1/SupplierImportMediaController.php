<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SupplierImportMedia;
use App\Models\SupplierImportToken;
use App\Services\CompanyStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Receives one image or video that the browser extension downloaded in the
 * owner's own browser. The marketplace CDN often blocks the ERP server but
 * not the paired browser; the job then copies this private upload into the
 * product instead of trying the CDN again.
 */
class SupplierImportMediaController extends Controller
{
    public function store(Request $request, CompanyStorageService $storage): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:image,video'],
            'original_url' => ['nullable', 'url', 'max:2048'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100'],
            'file' => ['required', 'file', 'max:122880', 'mimetypes:image/jpeg,image/png,image/webp,image/avif,image/gif,video/mp4,video/webm,video/quicktime,video/x-m4v'],
        ]);

        /** @var SupplierImportToken $token */
        $token = $request->attributes->get('supplier_import_token');
        $company = Company::query()->find($token->company_id);

        if (! $company) {
            return response()->json(['message' => __('The paired company no longer exists.')], 422);
        }

        $file = $data['file'];
        $kind = $data['kind'];
        $mime = strtolower((string) $file->getMimeType());

        if (! str_starts_with($mime, $kind.'/')) {
            return response()->json(['message' => __('The uploaded file is not a valid :kind.', ['kind' => $kind])], 422);
        }

        $limit = $kind === SupplierImportMedia::KIND_VIDEO ? 120 * 1024 * 1024 : 10 * 1024 * 1024;

        if ((int) $file->getSize() > $limit) {
            return response()->json(['message' => __('The uploaded :kind is too large.', ['kind' => $kind])], 422);
        }

        $extension = match (true) {
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'avif') => 'avif',
            str_contains($mime, 'gif') => 'gif',
            str_contains($mime, 'webm') => 'webm',
            str_contains($mime, 'quicktime') => 'mov',
            str_contains($mime, 'm4v') => 'm4v',
            str_contains($mime, 'mp4') => 'mp4',
            default => 'jpg',
        };

        $disk = $storage->privateDiskName();
        $directory = $storage->privateDirectory($company, 'supplier-import');
        $path = $file->storeAs($directory, Str::uuid().'.'.$extension, $disk);

        if (! $path) {
            return response()->json(['message' => __('The uploaded file could not be saved.')], 500);
        }

        $media = SupplierImportMedia::query()->create([
            'company_id' => $company->getKey(),
            'supplier_import_token_id' => $token->getKey(),
            'kind' => $kind,
            'path' => $path,
            'original_url' => $data['original_url'] ?? null,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $mime,
            'size' => (int) $file->getSize(),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return response()->json([
            'data' => [
                'id' => $media->getKey(),
                'kind' => $media->kind,
                'size' => $media->size,
            ],
        ], 201);
    }
}
