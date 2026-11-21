<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadAttachment;
use App\Models\Product;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Crm\AttentionQueueService;
use App\Services\StorefrontCustomerSession;
use App\Support\StorefrontApi\Phone;
use App\Support\StorefrontApi\QuoteDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A quotation request from the Next.js site's quote form (POST /api/v1/storefront/quote-requests).
 *
 * It lands on the CRM as a Lead (source "website"), with the products the buyer listed as
 * LeadItems, so the sales team answers it where they answer every other enquiry: it joins the
 * Needs attention list, and a Quotation is priced from it. The buyer gets a reference such as
 * "Q-2026-000123".
 *
 * The website sends its own `external_reference` (any unique string, for example one per form
 * submit) so a retry or a double click returns the request already received instead of making
 * a second one. `client_ip` is the visitor's address: the limiter counts per visitor, not per
 * website server.
 *
 * One optional file (`attachment`, a BOQ or datasheet) may come with it as multipart form data; the
 * rules are in QuoteDocument. A signed-in customer's `X-Customer-Token` ties the request to their
 * account, and `GET /account/quote-requests` lists their own requests (and no one else's).
 */
class StorefrontQuoteRequestController extends Controller
{
    public const MAX_ITEMS = 50;

    public const PER_PAGE = 10;

    public function __construct(
        protected CompanyContext $context,
        protected CompanyStorageService $storage,
        protected StorefrontCustomerSession $session,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'external_reference' => ['nullable', 'string', 'max:190'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:4000'],
            'source_page' => ['nullable', 'string', 'max:300'],
            'utm_source' => ['nullable', 'string', 'max:120'],
            'utm_medium' => ['nullable', 'string', 'max:120'],
            'utm_campaign' => ['nullable', 'string', 'max:120'],
            'items' => ['nullable', 'array', 'max:'.self::MAX_ITEMS],
            'items.*.product_slug' => ['nullable', 'string', 'max:255'],
            'items.*.name' => ['nullable', 'string', 'max:255', 'required_without:items.*.product_slug'],
            'items.*.model' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'string', 'max:60'],
            'items.*.unit_note' => ['nullable', 'string', 'max:60'],
            // The reason is the message: a short code the website words in Bangla or English itself.
            'attachment' => ['nullable', 'file', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value instanceof UploadedFile && ($problem = QuoteDocument::problem($value)) !== null) {
                    $fail($problem);
                }
            }],
        ]);

        $externalReference = filled($data['external_reference'] ?? null) ? $data['external_reference'] : null;

        if ($externalReference !== null) {
            // withTrashed: (company, external_reference) is unique, and a lead in Trash still holds its reference.
            $existing = Lead::query()->withTrashed()->where('external_reference', $externalReference)->first();

            if ($existing) {
                return response()->json(['data' => $this->transform($existing)]);
            }
        }

        $items = $this->resolveItems($data['items'] ?? []);
        // A signed-in customer's login only ever adds the link to their account; a missing or old token changes nothing.
        $customer = $this->session->resolve($request)['customer'] ?? null;

        $lead = DB::transaction(function () use ($data, $externalReference, $items, $customer): Lead {
            $lead = Lead::query()->create([
                'name' => trim($data['name']),
                'phone' => Phone::normalize($data['phone']),
                'email' => $data['email'] ?? null,
                'company_name' => $this->clean($data['company'] ?? null),
                'location' => $this->clean($data['location'] ?? null),
                'quantity_note' => $this->clean($data['quantity'] ?? null),
                'source' => 'website',
                'external_reference' => $externalReference,
                'status' => 'new',
                'interest' => $this->summarise($items),
                'note' => $this->clean($data['message'] ?? null),
                'source_page' => $this->clean($data['source_page'] ?? null),
                'utm_source' => $this->clean($data['utm_source'] ?? null),
                'utm_medium' => $this->clean($data['utm_medium'] ?? null),
                'utm_campaign' => $this->clean($data['utm_campaign'] ?? null),
                'submitted_by_customer_id' => $customer?->getKey(),
            ]);

            foreach ($items as $index => $item) {
                $lead->items()->create($item + ['sort_order' => $index]);
            }

            return $lead;
        });

        // The file is stored after the request is safe: a storage problem must not lose the request.
        $file = $request->file('attachment');

        if ($file instanceof UploadedFile) {
            $this->storeAttachment($lead, $file);
        }

        // A website lead is a person to answer, so it goes on the Needs attention list. A failure
        // here never loses the request.
        try {
            app(AttentionQueueService::class)->openedForLead($lead);
        } catch (\Throwable $exception) {
            Log::warning('Website quote request could not be added to Needs attention.', ['lead_id' => $lead->getKey(), 'error' => $exception->getMessage()]);
        }

        return response()->json(['data' => $this->transform($lead)], 201);
    }

    /** The signed-in customer's own requests, newest first (their account's "my quotation requests"). */
    public function index(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('storefront_customer');

        $page = Lead::query()
            ->where('submitted_by_customer_id', $customer->getKey())
            ->with(['items.product', 'attachments'])
            ->latest('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Lead $lead): array => $this->detail($lead))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    protected function storeAttachment(Lead $lead, UploadedFile $file): void
    {
        try {
            $path = $this->storage->putPrivate(
                $this->context->company(),
                'lead-attachments',
                Str::uuid()->toString().'.bin',
                (string) file_get_contents($file->getRealPath()),
            );

            $lead->attachments()->create([
                'filename' => QuoteDocument::cleanName($file),
                'mime' => QuoteDocument::mime($file),
                'size' => (int) $file->getSize(),
                'path' => $path,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Website quote request file could not be stored.', ['lead_id' => $lead->getKey(), 'error' => $exception->getMessage()]);
        }
    }

    /**
     * The lines as stored: a product the company really has is named by the product itself (and
     * linked to it); anything else keeps the name the buyer typed.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<array{product_id: int|null, name: string, model: string|null, quantity: string|null, unit_note: string|null}>
     */
    protected function resolveItems(array $lines): array
    {
        $slugs = collect($lines)->pluck('product_slug')->filter()->unique()->values();
        // Company-scoped by the model itself, so another company's product is never matched.
        $products = $slugs->isEmpty() ? collect() : Product::query()->whereIn('slug', $slugs)->get()->keyBy('slug');

        $items = [];

        foreach ($lines as $line) {
            $product = filled($line['product_slug'] ?? null) ? $products->get($line['product_slug']) : null;
            $name = $product?->name ?? $this->clean($line['name'] ?? null);

            if ($name === null) {
                // A slug that matches no product and no typed name: nothing to put on the request.
                continue;
            }

            $items[] = [
                'product_id' => $product?->getKey(),
                'name' => $name,
                'model' => $this->clean($line['model'] ?? null),
                'quantity' => $this->clean($line['quantity'] ?? null),
                'unit_note' => $this->clean($line['unit_note'] ?? null),
            ];
        }

        return $items;
    }

    /** "Name × quantity" per line, for the lead list; null when the buyer listed nothing. */
    protected function summarise(array $items): ?string
    {
        if ($items === []) {
            return null;
        }

        return collect($items)
            ->map(fn (array $item): string => $item['quantity'] !== null ? $item['name'].' × '.$item['quantity'] : $item['name'])
            ->implode(', ');
    }

    protected function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function transform(Lead $lead): array
    {
        return [
            'reference' => $lead->reference,
            'external_reference' => $lead->external_reference,
            'status' => $lead->status,
            'items_count' => $lead->items()->count(),
            'attachments_count' => $lead->attachments()->count(),
            'created_at' => $lead->created_at?->toIso8601String(),
        ];
    }

    /** What the buyer sent and where it stands: no staff notes, assignee or value. */
    protected function detail(Lead $lead): array
    {
        return [
            'reference' => $lead->reference,
            'status' => $lead->status,
            'company' => $lead->company_name,
            'location' => $lead->location,
            'quantity' => $lead->quantity_note,
            'message' => $lead->note,
            'items' => $lead->items->map(fn ($item): array => [
                'name' => $item->name,
                'model' => $item->model,
                'quantity' => $item->quantity,
                'unit_note' => $item->unit_note,
                'product_slug' => $item->product?->slug,
            ])->all(),
            'attachments' => $lead->attachments->map(fn (LeadAttachment $file): array => [
                'filename' => $file->filename,
                'size' => $file->size,
                'mime' => $file->mime,
            ])->all(),
            'created_at' => $lead->created_at?->toIso8601String(),
        ];
    }
}
