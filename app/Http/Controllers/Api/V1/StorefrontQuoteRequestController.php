<?php

namespace App\Http\Controllers\Api\V1;

use App\Filament\Resources\Leads\LeadResource;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAttachment;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Crm\AttentionQueueService;
use App\Services\Crm\FormLeadService;
use App\Services\QuoteRequestEmailService;
use App\Services\StorefrontCustomerSession;
use App\Services\StorefrontOrderTrackingService;
use App\Support\StorefrontApi\Phone;
use App\Support\StorefrontApi\QuoteDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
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
 * account, and `GET /account/quote-requests` lists their own requests (and no one else's). Each request also
 * carries the quotation staff priced for it (once it is sent) and, after staff turned that quotation into an
 * order, where that order is; the customer accepts a sent quotation with
 * `POST /account/quote-requests/{reference}/accept`.
 */
class StorefrontQuoteRequestController extends Controller
{
    public const MAX_ITEMS = 50;

    public const PER_PAGE = 10;

    /** The most extra answers (`details`) one request may carry. */
    public const MAX_DETAILS = 20;

    public function __construct(
        protected CompanyContext $context,
        protected CompanyStorageService $storage,
        protected StorefrontCustomerSession $session,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'external_reference' => ['nullable', 'string', 'max:190'],
            // The browser tab's key of the unfinished-form capture (POST /form-captures): its rows are converted.
            'capture_key' => ['nullable', 'string', 'max:64'],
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
            // Tasneem move, step 2a: the form's other answers that have no field of their own (machine type, gauge,
            // cylinder diameter, feeders, production target, preferred brand, delivery …), as labelled pairs.
            'details' => ['nullable', 'array', 'max:'.self::MAX_DETAILS],
            'details.*.label' => ['required', 'string', 'max:60'],
            'details.*.value' => ['nullable', 'string', 'max:500'],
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
                'request_details' => $this->details($data['details'] ?? []),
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

        // The visitor sent the form after all: their unfinished-form rows are no longer someone to chase. The
        // request is already saved: a failure here is logged and never turns the answer into an error.
        try {
            app(FormLeadService::class)->markConverted($data['capture_key'] ?? null, $lead->phone, $lead->email, $lead);
        } catch (\Throwable $exception) {
            Log::error('Website quote request saved, but its unfinished-form rows could not be marked converted.', [
                'lead_id' => $lead->getKey(),
                'company_id' => $lead->company_id,
                'error' => $exception->getMessage(),
            ]);
        }

        // A website lead is a person to answer, so it goes on the Needs attention list. A failure
        // here never loses the request.
        try {
            app(AttentionQueueService::class)->openedForLead($lead);
        } catch (\Throwable $exception) {
            Log::warning('Website quote request could not be added to Needs attention.', ['lead_id' => $lead->getKey(), 'error' => $exception->getMessage()]);
        }

        // The acknowledgment to the buyer and the alert to staff (each only when the owner set it up). A mail
        // problem never loses the request.
        try {
            app(QuoteRequestEmailService::class)->dispatchFor($lead);
        } catch (\Throwable $exception) {
            Log::warning('Website quote request e-mails could not be queued.', ['lead_id' => $lead->getKey(), 'error' => $exception->getMessage()]);
        }

        return response()->json(['data' => $this->transform($lead)], 201);
    }

    /**
     * Where a request stands, for a visitor who is not signed in (Tasneem move, step 2a; the Tasneem Knit website's
     * "track my quote"): the reference (ours, `Q-…`, or the website's own `external_reference`) and the phone the
     * request was sent with must both match. Only the status and what was asked for come back: no quotation prices,
     * notes or staff names. Counted per visitor (`client_ip`), 30 in 15 minutes.
     */
    public function track(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:190'],
            'phone' => ['required', 'string', 'max:40'],
        ]);

        $reference = trim($data['reference']);
        $phone = Phone::normalize($data['phone']);

        $lead = Lead::query()
            ->where('source', 'website')
            ->where(fn ($query) => $query->where('reference', $reference)->orWhere('external_reference', $reference))
            ->with('items')
            ->get()
            ->first(fn (Lead $lead): bool => $phone !== '' && Phone::normalize((string) $lead->phone) === $phone);

        if (! $lead) {
            return response()->json(['ok' => false, 'error' => 'request_not_found'], 404);
        }

        return response()->json(['data' => [
            'reference' => $lead->reference,
            'external_reference' => $lead->external_reference,
            'status' => $lead->status,
            'company' => $lead->company_name,
            'quantity' => $lead->quantity_note,
            'items' => $lead->items->map(fn ($item): array => [
                'name' => $item->name,
                'model' => $item->model,
                'quantity' => $item->quantity,
            ])->all(),
            'details' => $lead->request_details ?? [],
            'created_at' => $lead->created_at?->toIso8601String(),
            'updated_at' => $lead->updated_at?->toIso8601String(),
        ]]);
    }

    /** The signed-in customer's own requests, newest first (their account's "my quotation requests"). */
    public function index(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('storefront_customer');

        $page = Lead::query()
            ->where('submitted_by_customer_id', $customer->getKey())
            ->with(['items.product', 'attachments', 'quotations.items.product', 'quotations.convertedOrder.latestCourierBooking'])
            ->latest('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Lead $lead): array => $this->detail($lead))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * The signed-in customer accepts the quotation staff sent for their own request. Only a quotation that is
     * "sent" and still valid can be accepted; accepting twice answers the same as the first time. It only marks
     * the quotation accepted: staff then turn it into an order (Quotations → Accepted), which also moves the
     * lead to won. Staff are told in the notification bell and the request gets a line in its activity timeline.
     */
    public function accept(Request $request, string $reference): JsonResponse
    {
        $customer = $request->attributes->get('storefront_customer');

        $lead = Lead::query()
            ->where('submitted_by_customer_id', $customer->getKey())
            ->where('reference', $reference)
            ->first();

        if (! $lead) {
            return response()->json(['ok' => false, 'error' => 'request_not_found'], 404);
        }

        $quotation = $this->sharedQuotation($lead->quotations()->get());

        if (! $quotation) {
            return response()->json(['ok' => false, 'error' => 'no_quotation'], 409);
        }

        $outcome = DB::transaction(function () use ($quotation, $lead): string {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return 'closed';
            }

            if ($locked->status === 'accepted') {
                return 'already_accepted';
            }

            if ($locked->status !== 'sent') {
                return 'closed';
            }

            if ($this->isPastValidity($locked)) {
                return 'expired';
            }

            $locked->update(['status' => 'accepted']);

            LeadActivity::query()->create([
                'lead_id' => $lead->getKey(),
                'type' => 'note',
                'note' => 'The customer accepted quotation '.$locked->quotation_number.' from the website.',
            ]);

            return 'accepted';
        });

        if ($outcome === 'closed') {
            return response()->json(['ok' => false, 'error' => 'quotation_closed'], 409);
        }

        if ($outcome === 'expired') {
            return response()->json(['ok' => false, 'error' => 'quotation_expired'], 409);
        }

        if ($outcome === 'accepted') {
            $this->tellStaffAccepted($lead, $quotation);
        }

        $lead->load(['items.product', 'attachments', 'quotations.items.product', 'quotations.convertedOrder.latestCourierBooking']);

        return response()->json(['data' => $this->detail($lead)]);
    }

    /** Staff hear of an acceptance in the bell; a failure here never undoes the customer's acceptance. */
    protected function tellStaffAccepted(Lead $lead, Quotation $quotation): void
    {
        try {
            $company = $this->context->company();

            if ($company === null) {
                return;
            }

            app(BusinessNotificationService::class)->notifyCompany(
                $company,
                'quotation.accepted',
                'crm.manage',
                __('Quotation accepted by the customer'),
                __(':customer accepted quotation :number (request :reference).', [
                    'customer' => $lead->name,
                    'number' => $quotation->quotation_number,
                    'reference' => (string) $lead->reference,
                ]),
                ['lead_id' => (string) $lead->getKey(), 'quotation_id' => (string) $quotation->getKey()],
                LeadResource::getUrl('view', ['record' => $lead], panel: 'admin'),
                __('View request'),
            );
        } catch (\Throwable $exception) {
            Log::warning('Quotation acceptance could not be announced to staff.', ['lead_id' => $lead->getKey(), 'error' => $exception->getMessage()]);
        }
    }

    /**
     * The quotation the customer is shown for a request: the newest one staff have shared (anything but a draft).
     *
     * @param  iterable<int, Quotation>  $quotations
     */
    protected function sharedQuotation(iterable $quotations): ?Quotation
    {
        return collect($quotations)
            ->filter(fn (Quotation $quotation): bool => $quotation->status !== 'draft')
            ->sortByDesc('id')
            ->first();
    }

    /** A quotation is valid through the whole "valid until" day (the same rule as the nightly expiry command). */
    protected function isPastValidity(Quotation $quotation): bool
    {
        return $quotation->valid_until !== null && $quotation->valid_until->lt(today());
    }

    /** The quotation as the customer sees it: lines, totals, validity and whether the accept button applies. */
    protected function quotationView(?Quotation $quotation): ?array
    {
        if ($quotation === null) {
            return null;
        }

        $shared = in_array($quotation->status, ['sent', 'accepted'], true);
        $expired = $quotation->status === 'expired' || ($quotation->status === 'sent' && $this->isPastValidity($quotation));

        return [
            'number' => $quotation->quotation_number,
            'status' => $quotation->status,
            'valid_until' => $quotation->valid_until?->toDateString(),
            'is_expired' => $expired,
            'can_accept' => $quotation->status === 'sent' && ! $expired,
            'discount' => (float) $quotation->discount_amount,
            'total' => (float) $quotation->total_amount,
            'items' => $quotation->items->map(fn ($item): array => [
                'name' => $item->product?->name ?? $item->item_name,
                'variant_label' => $item->variant_label,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
            ])->all(),
            // The same signed page staff share on WhatsApp; only a sent or accepted quotation has one.
            'view_url' => $shared ? URL::signedRoute('quotation.public', ['quotationNumber' => $quotation->quotation_number]) : null,
        ];
    }

    /**
     * Where the order made from this request's quotation is: its stage, the delivery state and the courier parcel
     * (with the tracking number). Null until staff have turned a quotation into an order.
     */
    protected function trackingView(Lead $lead): ?array
    {
        $order = $lead->quotations
            ->filter(fn (Quotation $quotation): bool => $quotation->convertedOrder instanceof Order)
            ->sortByDesc('id')
            ->first()?->convertedOrder;

        if (! $order instanceof Order) {
            return null;
        }

        $tracking = app(StorefrontOrderTrackingService::class);
        $stage = $order->workflowStage();
        $delivery = $tracking->deliveryStatus($order);

        return [
            'order_number' => $order->order_number,
            'stage' => $stage,
            'stage_label' => Order::WORKFLOW_STAGES[$stage] ?? Order::STATUSES[$stage] ?? str($stage)->headline()->toString(),
            'delivery_status' => $delivery,
            'delivery_status_label' => Order::DELIVERY_STATUSES[$delivery] ?? str($delivery)->headline()->toString(),
            'courier' => $tracking->courier($order),
        ];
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

    /**
     * The extra answers as stored: trimmed, a pair without a label or a value dropped.
     *
     * @param  array<int, mixed>  $details
     * @return list<array{label: string, value: string}>|null
     */
    protected function details(array $details): ?array
    {
        $rows = collect($details)
            ->filter(fn ($row): bool => is_array($row))
            ->map(fn (array $row): array => ['label' => trim((string) ($row['label'] ?? '')), 'value' => trim((string) ($row['value'] ?? ''))])
            ->filter(fn (array $row): bool => $row['label'] !== '' && $row['value'] !== '')
            ->values()
            ->all();

        return $rows === [] ? null : $rows;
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

    /** What the buyer sent and where it stands: no staff notes, assignee or estimated value (the quotation's own prices are the buyer's to see). */
    protected function detail(Lead $lead): array
    {
        return [
            'reference' => $lead->reference,
            'status' => $lead->status,
            'company' => $lead->company_name,
            'location' => $lead->location,
            'quantity' => $lead->quantity_note,
            'message' => $lead->note,
            'details' => $lead->request_details ?? [],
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
            'quotation' => $this->quotationView($this->sharedQuotation($lead->quotations)),
            'tracking' => $this->trackingView($lead),
            'created_at' => $lead->created_at?->toIso8601String(),
        ];
    }
}
