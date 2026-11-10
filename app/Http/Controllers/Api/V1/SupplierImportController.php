<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupplierImport;
use App\Models\SupplierImportToken;
use App\Services\SupplierImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Receives one captured Alibaba/1688 product page from the paired extension. */
class SupplierImportController extends Controller
{
    public function store(Request $request, SupplierImportService $service): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'in:alibaba,1688'],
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

        $import = SupplierImport::query()->create([
            'company_id' => $token->company_id,
            'user_id' => $token->user_id,
            'supplier_import_token_id' => $token->getKey(),
            'source' => $data['source'],
            'source_url' => $data['source_url'],
            'title' => $data['title'] ?? $data['items'][0]['title'],
            'payload' => ['items' => $data['items']],
            'status' => SupplierImport::STATUS_PENDING,
        ]);

        return response()->json([
            'data' => [
                'id' => $import->getKey(),
                'status' => $import->status,
            ],
        ], 201);
    }
}
