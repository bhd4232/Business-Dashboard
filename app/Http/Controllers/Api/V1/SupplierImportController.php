<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupplierImport;
use App\Models\SupplierImportMedia;
use App\Models\SupplierImportToken;
use App\Services\SupplierImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Receives one captured Alibaba/1688 product page from the paired extension. */
class SupplierImportController extends Controller
{
    public function store(Request $request, SupplierImportService $service): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', Rule::in(array_keys(config('supplier_import.sources', [])))],
            'source_url' => ['required', 'url', 'max:2048'],
            'title' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:5'],
            'items.*.title' => ['required', 'string', 'max:500'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.currency' => ['nullable', 'string', 'max:8'],
            'items.*.moq' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'items.*.description' => ['nullable', 'string', 'max:20000'],
            'items.*.images' => ['nullable', 'array', 'max:15'],
            'items.*.images.*' => ['url', 'max:2048'],
            'items.*.videos' => ['nullable', 'array', 'max:8'],
            'items.*.videos.*' => ['url', 'max:2048'],
            'items.*.uploaded_images' => ['nullable', 'array', 'max:15'],
            'items.*.uploaded_images.*' => ['integer', 'min:1'],
            'items.*.uploaded_videos' => ['nullable', 'array', 'max:8'],
            'items.*.uploaded_videos.*' => ['integer', 'min:1'],
            'items.*.variants' => ['nullable', 'array', 'max:100'],
            'items.*.variants.*.options' => ['required_with:items.*.variants', 'array'],
            'items.*.variants.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.variants.*.moq' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! $service->isAllowedPage($data['source'], $data['source_url'])) {
            return response()->json(['message' => 'Capture a product page on Alibaba or 1688 itself.'], 422);
        }

        /** @var SupplierImportToken $token */
        $token = $request->attributes->get('supplier_import_token');

        $uploadedIds = collect($data['items'])
            ->flatMap(fn (array $item): array => [
                ...($item['uploaded_images'] ?? []),
                ...($item['uploaded_videos'] ?? []),
            ])
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $media = SupplierImportMedia::query()
            ->where('company_id', $token->company_id)
            ->whereNull('supplier_import_id')
            ->whereIn('id', $uploadedIds)
            ->get()
            ->keyBy('id');

        // Keep only uploads that belong to this company and match the slot
        // (an image upload cannot land in videos). The extension still sends
        // the original URLs, so the job can fall back if an upload is missing.
        $items = collect($data['items'])->map(function (array $item) use ($media): array {
            $ids = fn (string $field, string $kind): array => collect($item[$field] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $media->get($id)?->kind === $kind)
                ->unique()
                ->values()
                ->all();

            $item['uploaded_images'] = $ids('uploaded_images', SupplierImportMedia::KIND_IMAGE);
            $item['uploaded_videos'] = $ids('uploaded_videos', SupplierImportMedia::KIND_VIDEO);

            return $item;
        })->all();

        $import = DB::transaction(function () use ($data, $items, $media, $token): SupplierImport {
            $import = SupplierImport::query()->create([
                'company_id' => $token->company_id,
                'user_id' => $token->user_id,
                'supplier_import_token_id' => $token->getKey(),
                'source' => $data['source'],
                'source_url' => $data['source_url'],
                'title' => $data['title'] ?? (array_values($items)[0]['title'] ?? null),
                'payload' => ['items' => $items],
                'status' => SupplierImport::STATUS_PENDING,
            ]);

            if ($media->isNotEmpty()) {
                SupplierImportMedia::query()
                    ->whereIn('id', $media->keys())
                    ->whereNull('supplier_import_id')
                    ->update(['supplier_import_id' => $import->getKey()]);
            }

            return $import;
        });

        return response()->json([
            'data' => [
                'id' => $import->getKey(),
                'status' => $import->status,
            ],
        ], 201);
    }
}
