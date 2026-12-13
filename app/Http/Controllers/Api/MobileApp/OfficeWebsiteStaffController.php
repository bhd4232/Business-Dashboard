<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Filament\Resources\FormLeads\FormLeadResource;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FormLead;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StorefrontBlogComment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\FormLeadService;
use App\Services\Crm\LeadOutreachService;
use App\Services\Inventory\StockDeskService;
use App\Services\MobileAppStaffAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The website staff's daily work on the IMS app (website-admin move, step 3 part 1; docs/website-admin-move/PLAN.md):
 * what the Noor Solar website's own staff app did, now on the ERP for every company with a website.
 *
 * - Leads: list (filters "not contacted yet" and "follow-up due", as on the web), one lead with its items and
 *   history, log a call / WhatsApp / e-mail / visit, set or clear the follow-up date, change the status.
 * - Unfinished forms: list, set status and note, convert to a lead.
 * - Stock desk: the summary cards and the ledger between two Dhaka days, and record a sale, goods in, return or
 *   count correction.
 * - Blog comments: list and approve / hide / put back to waiting.
 *
 * Every rule is the web's own: the same permissions (CRM view / manage, inventory view and the stock desk's own
 * record rules, settings manager for blog comments), and the same services (LeadOutreachService, FormLeadService,
 * StockDeskService and the resources' own helpers). Lists span the companies the person may open, like the other
 * office lists; a change names its company in the address.
 */
class OfficeWebsiteStaffController extends Controller
{
    public const LIST_LIMIT = 80;

    public const HISTORY_LIMIT = 50;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
    ) {}

    // ------------------------------------------------------------------ leads

    public function leads(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('crm.view')) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', ''));
        $filter = trim((string) $request->query('filter', ''));
        $source = trim((string) $request->query('source', ''));
        $search = trim((string) $request->query('q', ''));
        $items = [];

        foreach ($this->scopedCompanies($request, $user) as $company) {
            $this->context->within($company, function () use ($company, $status, $filter, $source, $search, &$items): void {
                $rows = Lead::query()
                    ->when(array_key_exists($status, Lead::STATUSES), fn (Builder $q) => $q->where('status', $status))
                    ->when($source !== '', fn (Builder $q) => $q->where('source', $source))
                    ->when($filter === 'not_contacted', fn (Builder $q) => $q->whereNull('last_contacted_at')->whereIn('status', ['new', 'contacted', 'quoted']))
                    ->when($filter === 'follow_up_due', fn (Builder $q) => $q->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now()->endOfDay())->whereNotIn('status', ['won', 'lost']))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('reference', 'like', '%'.$search.'%')))
                    ->latest('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $lead) {
                    $items[] = [...$this->companyKeys($company), ...$this->leadRow($lead)];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function lead(Request $request, int $company, int $lead): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.view', function (Company $company, User $user) use ($lead): JsonResponse {
            $record = Lead::query()->with(['items', 'assignedUser:id,name'])->findOrFail($lead);
            $activities = LeadActivity::query()
                ->with('user:id,name')
                ->where('lead_id', $record->getKey())
                ->latest('created_at')
                ->latest('id')
                ->limit(self::HISTORY_LIMIT)
                ->get();

            return response()->json(['ok' => true, 'lead' => [
                ...$this->companyKeys($company),
                ...$this->leadRow($record),
                'company_name_of_buyer' => $record->company_name,
                'location' => $record->location,
                'quantity_note' => $record->quantity_note,
                'note' => $record->note,
                'source_page' => $record->source_page,
                'utm' => array_filter(['source' => $record->utm_source, 'medium' => $record->utm_medium, 'campaign' => $record->utm_campaign]),
                'assigned_to' => $record->assignedUser?->name,
                'items' => $record->items->map(fn ($item): array => [
                    'name' => (string) $item->name,
                    'model' => $item->model,
                    'quantity' => $item->quantity,
                    'unit_note' => $item->unit_note,
                ])->values()->all(),
                'activities' => $activities->map(fn (LeadActivity $activity): array => [
                    'id' => (int) $activity->getKey(),
                    'type' => (string) $activity->type,
                    'type_label' => __(LeadActivity::TYPES[$activity->type] ?? ucfirst((string) $activity->type)),
                    'outcome' => $activity->outcome,
                    'outcome_label' => $activity->outcome !== null ? __(LeadActivity::OUTCOMES[$activity->outcome] ?? (string) $activity->outcome) : null,
                    'note' => $activity->note,
                    'by' => $activity->user?->name,
                    'at' => $activity->created_at?->toIso8601String(),
                ])->values()->all(),
                'can_manage' => $user->hasPermission('crm.manage'),
                'statuses' => $this->options(Lead::STATUSES),
                'channels' => $this->options(array_combine(LeadActivity::CHANNELS, array_map(fn (string $channel): string => LeadActivity::TYPES[$channel] ?? ucfirst($channel), LeadActivity::CHANNELS))),
                'outcomes' => $this->options(LeadActivity::OUTCOMES),
            ]]);
        });
    }

    public function logContact(Request $request, int $company, int $lead): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function (Company $company, User $user) use ($request, $lead): JsonResponse {
            $data = $request->validate([
                'channel' => ['required', 'string', Rule::in(LeadActivity::CHANNELS)],
                'outcome' => ['required', 'string', Rule::in(array_keys(LeadActivity::OUTCOMES))],
                'note' => ['nullable', 'string', 'max:500'],
                'follow_up_at' => ['nullable', 'date', 'after_or_equal:today'],
            ]);
            $record = Lead::query()->findOrFail($lead);

            app(LeadOutreachService::class)->record(
                $record,
                $data['channel'],
                $data['outcome'],
                $data['note'] ?? null,
                filled($data['follow_up_at'] ?? null) ? Carbon::parse($data['follow_up_at']) : null,
                $user,
            );

            return response()->json(['ok' => true, 'message' => __('Contact logged.'), 'lead' => $this->leadRow($record->fresh())]);
        });
    }

    public function followUp(Request $request, int $company, int $lead): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function (Company $company, User $user) use ($request, $lead): JsonResponse {
            $data = $request->validate(['follow_up_at' => ['nullable', 'date', 'after_or_equal:today']]);
            $record = Lead::query()->findOrFail($lead);
            $date = filled($data['follow_up_at'] ?? null) ? Carbon::parse($data['follow_up_at']) : null;

            app(LeadOutreachService::class)->setFollowUp($record, $date, $user);

            return response()->json([
                'ok' => true,
                'message' => $date === null ? __('Follow-up cleared.') : __('Follow-up set.'),
                'lead' => $this->leadRow($record->fresh()),
            ]);
        });
    }

    public function leadStatus(Request $request, int $company, int $lead): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function () use ($request, $lead): JsonResponse {
            $data = $request->validate(['status' => ['required', 'string', Rule::in(array_keys(Lead::STATUSES))]]);
            $record = Lead::query()->findOrFail($lead);
            $record->update(['status' => $data['status']]);

            return response()->json(['ok' => true, 'message' => __('Saved'), 'lead' => $this->leadRow($record->fresh())]);
        });
    }

    // ------------------------------------------------------- unfinished forms

    public function forms(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('crm.view')) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', 'open'));
        $canManage = $user->hasPermission('crm.manage');
        $items = [];

        foreach ($this->scopedCompanies($request, $user) as $company) {
            $this->context->within($company, function () use ($company, $status, $canManage, &$items): void {
                $rows = FormLead::query()
                    ->listed()
                    ->when($status === 'open', fn (Builder $q) => $q->open())
                    ->when(array_key_exists($status, FormLead::STATUSES), fn (Builder $q) => $q->where('status', $status))
                    ->latest('updated_at')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $form) {
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $form->getKey(),
                        'name' => $form->displayName(),
                        'phone' => $form->phone,
                        'email' => $form->email,
                        'location' => $form->location,
                        'form' => (string) $form->form_id,
                        'form_label' => $form->formLabel(),
                        'product_name' => $form->product_name,
                        'page_path' => $form->page_path,
                        'status' => (string) $form->status,
                        'status_label' => __(FormLead::STATUSES[$form->status] ?? (string) $form->status),
                        'known_customer' => (bool) $form->known_customer,
                        'note' => $form->note,
                        'lead_id' => $form->lead_id !== null ? (int) $form->lead_id : null,
                        'updated_at' => $form->updated_at?->toIso8601String(),
                        'can_set_status' => $canManage && $form->status !== FormLead::STATUS_CONVERTED,
                        'can_convert' => $canManage && $form->lead_id === null,
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['updated_at'], (string) $a['updated_at']));

        return response()->json([
            'ok' => true,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
            'statuses' => $this->options(array_intersect_key(FormLead::STATUSES, array_flip(FormLead::STAFF_STATUSES))),
        ]);
    }

    public function formStatus(Request $request, int $company, int $form): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function () use ($request, $form): JsonResponse {
            $data = $request->validate([
                'status' => ['required', 'string', Rule::in(FormLead::STAFF_STATUSES)],
                'note' => ['nullable', 'string', 'max:2000'],
            ]);
            $record = FormLead::query()->findOrFail($form);

            if ($record->status === FormLead::STATUS_CONVERTED) {
                return $this->refused(__('This form is already converted.'));
            }

            FormLeadResource::setStatus($record, $data['status'], $data['note'] ?? null);

            return response()->json(['ok' => true, 'message' => __('Saved')]);
        });
    }

    public function formConvert(Request $request, int $company, int $form): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function (Company $company, User $user) use ($form): JsonResponse {
            $record = FormLead::query()->findOrFail($form);

            if ($record->lead_id !== null) {
                return $this->refused(__('This form is already converted.'));
            }

            [$lead] = app(FormLeadService::class)->convertToLead($record, $user);

            return response()->json([
                'ok' => true,
                'message' => __('Lead :reference made', ['reference' => (string) $lead->reference]),
                'lead_id' => (int) $lead->getKey(),
            ]);
        });
    }

    // ------------------------------------------------------------- stock desk

    public function stock(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('inventory.view')) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'type' => ['nullable', 'string', Rule::in(StockDeskService::LEDGER_TYPES)],
        ]);
        $desk = app(StockDeskService::class);
        $companies = [];

        foreach ($this->scopedCompanies($request, $user) as $company) {
            $companies[] = $this->context->within($company, function () use ($company, $desk, $user, $data): array {
                $ledger = $desk->ledgerQuery($data['from'] ?? null, $data['to'] ?? null, $data['type'] ?? null, $user);
                $rows = (clone $ledger)->with('product:id,name,unit')->limit(self::LIST_LIMIT)->get();

                return [
                    ...$this->companyKeys($company),
                    'summary' => $desk->summary($user),
                    'ledger' => $rows->map(fn (StockMovement $row): array => [
                        'id' => (int) $row->getKey(),
                        'type' => (string) $row->type,
                        'type_label' => __(StockMovement::TYPES[$row->type] ?? (string) $row->type),
                        'product_id' => (int) $row->product_id,
                        'product_name' => (string) ($row->product?->name ?? ''),
                        'unit' => $row->product?->unit,
                        'quantity' => (int) $row->quantity,
                        'unit_price' => $row->unit_price !== null ? $this->decimal($row->unit_price) : null,
                        'customer_name' => $row->customer_name,
                        'customer_phone' => $row->customer_phone,
                        'note' => $row->note,
                        'at' => $row->created_at?->toIso8601String(),
                    ])->values()->all(),
                    'totals' => $desk->ledgerTotals($ledger),
                    'can_record' => array_values(array_filter(array_keys(StockDeskService::KINDS), fn (string $kind): bool => $desk->canRecord($user, $kind))),
                ];
            });
        }

        return response()->json(['ok' => true, 'companies' => $companies, 'kinds' => $this->options(StockDeskService::KIND_LABELS)]);
    }

    public function stockRecord(Request $request, int $company): JsonResponse
    {
        return $this->inCompanyAny($request, $company, ['inventory.sell', 'inventory.create'], function (Company $company, User $user) use ($request): JsonResponse {
            $data = $request->validate([
                'product_id' => ['required', 'integer'],
                'kind' => ['required', 'string', Rule::in(array_keys(StockDeskService::KINDS))],
                'quantity' => ['nullable', 'integer'],
                'counted' => ['nullable', 'integer'],
                'unit_price' => ['nullable', 'numeric', 'min:0'],
                'customer_name' => ['nullable', 'string', 'max:120'],
                'customer_phone' => ['nullable', 'string', 'max:30'],
                'lead_id' => ['nullable', 'integer'],
                'note' => ['nullable', 'string', 'max:1000'],
            ]);
            $product = Product::query()->findOrFail((int) $data['product_id']);
            $movement = app(StockDeskService::class)->record($product, $data['kind'], $data, $user);

            return response()->json([
                'ok' => true,
                'message' => __('Saved'),
                'movement_id' => (int) $movement->getKey(),
                'stock' => (int) $product->fresh()->stock,
            ]);
        });
    }

    // ---------------------------------------------------------- blog comments

    public function comments(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->canManageSettings()) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', ''));
        $items = [];

        foreach ($this->scopedCompanies($request, $user) as $company) {
            $this->context->within($company, function () use ($company, $status, &$items): void {
                $rows = StorefrontBlogComment::query()
                    ->with('post:id,title,slug')
                    ->when(array_key_exists($status, StorefrontBlogComment::STATUSES), fn (Builder $q) => $q->where('status', $status))
                    ->latest('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $comment) {
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $comment->getKey(),
                        'post_title' => (string) ($comment->post?->title ?? ''),
                        'post_slug' => $comment->post?->slug,
                        'author_name' => (string) $comment->author_name,
                        'author_email' => $comment->author_email,
                        'company' => $comment->company_name,
                        'content' => (string) $comment->content,
                        'is_reply' => $comment->parent_id !== null,
                        'likes' => (int) $comment->likes_count,
                        'status' => (string) $comment->status,
                        'status_label' => __(StorefrontBlogComment::STATUSES[$comment->status] ?? (string) $comment->status),
                        'created_at' => $comment->created_at?->toIso8601String(),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));

        return response()->json([
            'ok' => true,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
            'statuses' => $this->options(StorefrontBlogComment::STATUSES),
        ]);
    }

    public function commentStatus(Request $request, int $company, int $comment): JsonResponse
    {
        /** @var User $user */
        $user = $this->user($request);

        if (! $user->canManageSettings()) {
            return $this->forbidden();
        }

        return $this->inCompanyAny($request, $company, [], function () use ($request, $comment): JsonResponse {
            $data = $request->validate(['status' => ['required', 'string', Rule::in(array_keys(StorefrontBlogComment::STATUSES))]]);
            StorefrontBlogCommentResource::moderate(StorefrontBlogComment::query()->findOrFail($comment), $data['status']);

            return response()->json(['ok' => true, 'message' => __('Saved')]);
        });
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<string, mixed> */
    protected function leadRow(Lead $lead): array
    {
        $due = $lead->next_follow_up_at !== null
            && $lead->next_follow_up_at->lte(now()->endOfDay())
            && ! in_array($lead->status, ['won', 'lost'], true);

        return [
            'id' => (int) $lead->getKey(),
            'reference' => $lead->reference,
            'name' => (string) $lead->name,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'source' => $lead->source,
            'status' => (string) $lead->status,
            'status_label' => __(Lead::STATUSES[$lead->status] ?? (string) $lead->status),
            'interest' => $lead->interest,
            'contact_attempts' => (int) $lead->contact_attempts,
            'last_contacted_at' => $lead->last_contacted_at?->toIso8601String(),
            'next_follow_up_at' => $lead->next_follow_up_at?->toIso8601String(),
            'follow_up_due' => $due,
            'created_at' => $lead->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    protected function options(array $labels): array
    {
        return collect($labels)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => __($label)])->values()->all();
    }

    protected function user(Request $request): User
    {
        return $request->attributes->get('mobile_app_user');
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        return $this->inCompanyAny($request, $companyId, [$permission], $read);
    }

    /**
     * The company named in the address, if the person may open it, with one of the permissions (none: the caller
     * checked already).
     *
     * @param  list<string>  $permissions
     * @param  callable(Company, User): JsonResponse  $read
     */
    protected function inCompanyAny(Request $request, int $companyId, array $permissions, callable $read): JsonResponse
    {
        $user = $this->user($request);

        if ($permissions !== [] && ! collect($permissions)->contains(fn (string $permission): bool => $user->hasPermission($permission))) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * The companies a list covers: every company of the person, or only `?company=` when the app's
     * website picker chose one (owner, 2026-12-13). A company the person may not open gives an empty list.
     */
    protected function scopedCompanies(Request $request, \App\Models\User $user): \Illuminate\Support\Collection
    {
        $only = (int) $request->query('company', 0);

        return $this->staffAccess->companiesFor($user)->when($only > 0, fn ($c) => $c->where('id', $only))->values();
    }
}
