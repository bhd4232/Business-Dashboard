<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Support\CompanyMedia;
use App\Support\WebsiteContent\WebsiteContentTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The website content on the IMS app (website-admin move, step 3 part 2; docs/website-admin-move/PLAN.md): what the
 * web shows under Site → Website content, for every company with a website.
 *
 * - `GET content`: the kinds the person may open (WebsiteContentTypes), each with its fields, so the app draws its
 *   forms from the server and a new field needs no app release.
 * - `GET content/{type}`: the items of every company the person may open (search with `q`).
 * - `GET / POST / PATCH content/{type}/{company}[/{id}]`: open, add and change one item. A field with a Bangla version
 *   is also written and read as `<field>_bn`. Only the fields the app is given can change; a slug (and a redirect's old
 *   address) must be free within the company, Trash included, as on the web.
 * - `POST content/{type}/{company}/{id}/picture`: upload (or, with `remove`, clear) one picture, into the same folder
 *   as the web's upload.
 * - `DELETE content/{type}/{company}/{id}`: with `confirm` = the item's name, typed as on the web; the item goes to
 *   Trash.
 * - `GET / PATCH settings/{company}`: the Next.js website's plain text settings (contact, about, guest-post portal,
 *   process, warranty, Google profile). Lists (offices, steps …) stay on the web for now.
 *
 * Who may do what is the web screen's own answer (`canViewAny()`, `canCreate()`, `canEdit()`, `canDelete()` of the
 * resource), so the app never has a rule of its own.
 */
class OfficeWebsiteContentController extends Controller
{
    public const LIST_LIMIT = 100;

    public const PICTURE_MAX_KB = 2048;

    /**
     * The Next.js website's plain text settings the app may change, with their checks (the web form's own limits).
     *
     * @var array<string, array<string, mixed>>
     */
    public const SETTINGS_FIELDS = [
        'tagline' => ['kind' => 'text', 'max' => 191],
        'contact_address' => ['kind' => 'long', 'max' => 500],
        'legal_name' => ['kind' => 'text', 'max' => 191],
        'about_headline' => ['kind' => 'text', 'max' => 191],
        'about_body' => ['kind' => 'long', 'max' => 3000],
        'process_headline' => ['kind' => 'text', 'max' => 191],
        'process_subheadline' => ['kind' => 'long', 'max' => 500],
        'closing_cta_headline' => ['kind' => 'text', 'max' => 191],
        'closing_cta_subheadline' => ['kind' => 'long', 'max' => 600],
        'portal_is_open' => ['kind' => 'bool'],
        'portal_domain_rating' => ['kind' => 'int', 'min' => 0, 'max' => 100],
        'portal_contact_phone' => ['kind' => 'text', 'max' => 40],
        'portal_contact_whatsapp' => ['kind' => 'text', 'max' => 40],
        'portal_contact_email' => ['kind' => 'email', 'max' => 191],
        'portal_niches' => ['kind' => 'text', 'max' => 500],
        'warranty_manufacturer_text' => ['kind' => 'long', 'max' => 600],
        'warranty_support_text' => ['kind' => 'long', 'max' => 800],
        'warranty_claim_text' => ['kind' => 'long', 'max' => 800],
        'google_business_profile_url' => ['kind' => 'url', 'max' => 500],
        'google_maps_url' => ['kind' => 'url', 'max' => 500],
        'google_review_url' => ['kind' => 'url', 'max' => 500],
        'google_place_id' => ['kind' => 'text', 'max' => 191],
    ];

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
    ) {}

    // ------------------------------------------------------------------ the kinds

    public function types(Request $request): JsonResponse
    {
        $types = [];

        foreach (WebsiteContentTypes::all() as $key => $type) {
            if (! $type['resource']::canViewAny()) {
                continue;
            }

            $model = new $type['model'];
            $translatable = method_exists($model, 'translatableFields') ? $model->translatableFields() : [];

            $types[] = [
                'type' => $key,
                'label' => __($type['label']),
                'title_field' => $type['title'],
                'can_create' => $type['creatable'] && $type['resource']::canCreate(),
                'fields' => collect($type['fields'])->map(fn (array $field, string $name): array => [
                    'name' => $name,
                    'kind' => $field['kind'],
                    'max' => $field['max'] ?? null,
                    'min' => $field['min'] ?? null,
                    'required' => (bool) ($field['required'] ?? false),
                    'options' => $field['options'] ?? null,
                    'bangla' => in_array($name, $translatable, true),
                ])->values()->all(),
                'pictures' => $type['pictures'],
                'readonly' => $type['readonly'] ?? [],
            ];
        }

        return response()->json(['ok' => true, 'types' => $types]);
    }

    // ------------------------------------------------------------------ the items

    public function index(Request $request, string $type): JsonResponse
    {
        $definition = WebsiteContentTypes::find($type);

        if ($definition === null) {
            return $this->notFound();
        }

        if (! $definition['resource']::canViewAny()) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query('q', ''));
        $items = [];

        foreach ($this->scopedCompanies($request, $this->user($request)) as $company) {
            $this->context->within($company, function () use ($company, $definition, $search, &$items): void {
                $query = $definition['model']::query()
                    ->when($search !== '', fn (Builder $q) => $q->where($definition['title'], 'like', '%'.addcslashes($search, '%_\\').'%'))
                    ->limit(self::LIST_LIMIT);

                foreach ($definition['order'] as [$column, $direction]) {
                    $query->orderBy($column, $direction);
                }

                foreach ($query->get() as $record) {
                    $items[] = $this->row($company, $definition, $record);
                }
            });
        }

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function show(Request $request, string $type, int $company, int $id): JsonResponse
    {
        return $this->withRecord($request, $type, $company, $id, function (Company $company, array $definition, Model $record): JsonResponse {
            if (! $definition['resource']::canViewAny()) {
                return $this->forbidden();
            }

            return response()->json([
                'ok' => true,
                'item' => $this->row($company, $definition, $record),
                'can_edit' => $this->canEdit($definition, $record),
                'can_delete' => $definition['resource']::canDelete($record),
            ]);
        });
    }

    public function store(Request $request, string $type, int $company): JsonResponse
    {
        $definition = WebsiteContentTypes::find($type);

        if ($definition === null) {
            return $this->notFound();
        }

        if (! $definition['creatable'] || ! $definition['resource']::canCreate()) {
            return $this->forbidden();
        }

        return $this->inCompany($request, $company, function (Company $company) use ($request, $definition): JsonResponse {
            $record = new $definition['model'];
            $record->company_id = $company->getKey();
            $this->fill($request, $definition, $record, creating: true);
            $record->save();

            return response()->json([
                'ok' => true,
                'message' => $this->savedMessage($record, __('Created.')),
                'item' => $this->row($company, $definition, $record->refresh()),
            ], 201);
        });
    }

    public function update(Request $request, string $type, int $company, int $id): JsonResponse
    {
        return $this->withRecord($request, $type, $company, $id, function (Company $company, array $definition, Model $record) use ($request): JsonResponse {
            if (! $this->canEdit($definition, $record)) {
                return $this->forbidden();
            }

            $this->fill($request, $definition, $record, creating: false);
            $record->save();

            return response()->json([
                'ok' => true,
                'message' => $this->savedMessage($record, __('Saved.')),
                'item' => $this->row($company, $definition, $record->refresh()),
            ]);
        });
    }

    public function picture(Request $request, string $type, int $company, int $id): JsonResponse
    {
        return $this->withRecord($request, $type, $company, $id, function (Company $company, array $definition, Model $record) use ($request): JsonResponse {
            if (! $this->canEdit($definition, $record) || $definition['pictures'] === []) {
                return $this->forbidden();
            }

            $data = $request->validate([
                'field' => ['required', 'string', Rule::in($definition['pictures'])],
                'remove' => ['sometimes', 'boolean'],
                'picture' => ['required_without:remove', 'nullable', 'image', 'max:'.self::PICTURE_MAX_KB],
            ]);

            $field = $data['field'];

            if ($request->boolean('remove')) {
                // The file itself stays, as on the web: other items or the Media Hub may still use it.
                $record->setAttribute($field, null);
                $record->save();

                return response()->json(['ok' => true, 'message' => __('Picture removed.'), 'item' => $this->row($company, $definition, $record->refresh())]);
            }

            $path = $request->file('picture')->store(
                CompanyMedia::publicDirectory($definition['area'], $record),
                CompanyMedia::publicDiskName(),
            );

            if (! is_string($path) || $path === '') {
                return $this->refused(__('The picture could not be saved. Please try again.'));
            }

            $record->setAttribute($field, $path);
            $record->save();

            return response()->json(['ok' => true, 'message' => __('Picture saved.'), 'item' => $this->row($company, $definition, $record->refresh())]);
        });
    }

    /**
     * A picture to put inside a blog article's text: stored next to the covers, and its address sent back so the app
     * writes it into the Markdown text (as the web editor's picture button does). Only for blog posts.
     */
    public function inlinePicture(Request $request, string $type, int $company, int $id): JsonResponse
    {
        if ($type !== 'blog_posts') {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->withRecord($request, $type, $company, $id, function (Company $company, array $definition, Model $record) use ($request): JsonResponse {
            if (! $this->canEdit($definition, $record)) {
                return $this->forbidden();
            }

            $request->validate(['picture' => ['required', 'image', 'max:'.self::PICTURE_MAX_KB]]);

            $path = $request->file('picture')->store(
                CompanyMedia::publicDirectory($definition['area'].'/inline', $record),
                CompanyMedia::publicDiskName(),
            );

            if (! is_string($path) || $path === '') {
                return $this->refused(__('The picture could not be saved. Please try again.'));
            }

            return response()->json(['ok' => true, 'message' => __('Picture saved.'), 'url' => $this->pictureUrl($path, $record)]);
        });
    }

    public function destroy(Request $request, string $type, int $company, int $id): JsonResponse
    {
        return $this->withRecord($request, $type, $company, $id, function (Company $company, array $definition, Model $record) use ($request): JsonResponse {
            if (! $definition['resource']::canDelete($record)) {
                return $this->forbidden();
            }

            // Delete = type the name, then Trash (owner rule 2026-11-01): the app asks for the name as the web does.
            if (trim((string) $request->input('confirm', '')) !== $this->title($definition, $record)) {
                return $this->refused(__('This does not match the name shown above. Copy it and paste it here.'));
            }

            $record->delete();

            return response()->json(['ok' => true, 'message' => __('Moved to Trash.')]);
        });
    }

    // ------------------------------------------------------------------ Next.js website settings

    public function settings(Request $request, int $company): JsonResponse
    {
        if (! StorefrontSettingResource::canViewAny()) {
            return $this->forbidden();
        }

        return $this->inCompany($request, $company, function (Company $company): JsonResponse {
            $setting = StorefrontSetting::nextjsFor((int) $company->getKey());

            if ($setting === null) {
                return $this->notFound();
            }

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                'settings' => $this->settingsRow($setting),
                'fields' => collect(self::SETTINGS_FIELDS)->map(fn (array $field, string $name): array => [
                    'name' => $name,
                    'kind' => $field['kind'],
                    'max' => $field['max'] ?? null,
                    'min' => $field['min'] ?? null,
                    'bangla' => in_array($name, $setting->translatableFields(), true),
                ])->values()->all(),
                'can_edit' => StorefrontSettingResource::canEdit($setting),
            ]);
        });
    }

    public function updateSettings(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company) use ($request): JsonResponse {
            $setting = StorefrontSetting::nextjsFor((int) $company->getKey());

            if ($setting === null) {
                return $this->notFound();
            }

            if (! StorefrontSettingResource::canEdit($setting)) {
                return $this->forbidden();
            }

            $translatable = $setting->translatableFields();
            $data = $request->validate($this->rules(self::SETTINGS_FIELDS, $translatable, creating: false));
            $this->apply($setting, self::SETTINGS_FIELDS, $translatable, $data);
            $setting->save();

            return response()->json(['ok' => true, 'message' => __('Saved.'), 'settings' => $this->settingsRow($setting->refresh())]);
        });
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Checks and writes what the app sent: the type's own fields, their Bangla versions, and the type's own rules
     * (a free slug, a redirect's addresses).
     *
     * @param  array<string, mixed>  $definition
     */
    protected function fill(Request $request, array $definition, Model $record, bool $creating): void
    {
        $translatable = method_exists($record, 'translatableFields') ? $record->translatableFields() : [];
        $data = $request->validate($this->rules($definition['fields'], $translatable, $creating));

        if (array_key_exists('slug', $definition['fields']) && filled($data['slug'] ?? null)) {
            if (! preg_match('/^[A-Za-z0-9_-]+$/', (string) $data['slug'])) {
                throw ValidationException::withMessages(['slug' => __('Use English letters, numbers and hyphens only.')]);
            }

            $this->mustBeFree($record, 'slug', $this->slugFor($record, (string) $data['slug']));
        }

        if ($record instanceof StorefrontRedirect) {
            $this->checkRedirect($record, $data);
        }

        $this->apply($record, $definition['fields'], $translatable, $data);

        // A new item without a slug gets one from its name (the model makes it); it must still be free.
        if ($creating && array_key_exists('slug', $definition['fields']) && blank($data['slug'] ?? null)) {
            $this->mustBeFree($record, 'slug', $this->slugFor($record, (string) $record->getAttribute($definition['title'])));
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  list<string>  $translatable
     * @return array<string, list<mixed>>
     */
    protected function rules(array $fields, array $translatable, bool $creating): array
    {
        $rules = [];

        foreach ($fields as $name => $field) {
            $base = match ($field['kind']) {
                'bool' => ['boolean'],
                'int' => array_values(array_filter(['integer', isset($field['min']) ? 'min:'.$field['min'] : 'min:0', isset($field['max']) ? 'max:'.$field['max'] : null])),
                'date' => ['date'],
                'url' => ['string', 'url:http,https', 'max:'.($field['max'] ?? 500)],
                'email' => ['string', 'email', 'max:'.($field['max'] ?? 191)],
                'enum' => ['string', Rule::in($field['options'] ?? [])],
                default => array_values(array_filter(['string', isset($field['max']) ? 'max:'.$field['max'] : null])),
            };

            $required = ($field['required'] ?? false) === true;
            $rules[$name] = [...($creating && $required ? ['required'] : ['sometimes', $required ? 'required' : 'nullable']), ...$base];

            if (in_array($name, $translatable, true)) {
                $rules[$name.'_bn'] = ['sometimes', 'nullable', 'string', ...(isset($field['max']) && in_array($field['kind'], ['text', 'long'], true) ? ['max:'.$field['max']] : [])];
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  list<string>  $translatable
     * @param  array<string, mixed>  $data
     */
    protected function apply(Model $record, array $fields, array $translatable, array $data): void
    {
        foreach ($fields as $name => $field) {
            if (array_key_exists($name, $data)) {
                $value = $data[$name];
                $value = match ($field['kind']) {
                    'bool' => (bool) $value,
                    'int' => $value === null ? null : (int) $value,
                    'date' => $value === null ? null : Carbon::parse($value),
                    default => is_string($value) ? trim($value) : $value,
                };

                $record->setAttribute($name, $field['kind'] === 'text' && $value === '' ? null : $value);
            }

            if (in_array($name, $translatable, true) && array_key_exists($name.'_bn', $data)) {
                $record->setTranslation($name, 'bn', $data[$name.'_bn']);
            }
        }
    }

    /** The slug the model will save (its own rule; a verified review has it in its `saving` hook). */
    protected function slugFor(Model $record, string $value): string
    {
        return method_exists($record, 'normalizeSlug')
            ? $record::normalizeSlug($value)
            : (Str::of($value)->trim()->slug()->limit(120, '')->toString() ?: 'review');
    }

    /** A slug or an old address is used once per company, Trash included (the table's own unique key). */
    protected function mustBeFree(Model $record, string $column, string $value): void
    {
        $taken = $record::query()
            ->withoutGlobalScopes() // Trash included on purpose: the unique key covers it.
            ->where('company_id', $record->company_id)
            ->where($column, $value)
            ->when($record->exists, fn (Builder $q) => $q->whereKeyNot($record->getKey()))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([$column => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')]);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function checkRedirect(StorefrontRedirect $redirect, array $data): void
    {
        $source = StorefrontRedirect::normalizeSource((string) ($data['source'] ?? $redirect->source));
        $destination = (string) ($data['destination'] ?? $redirect->destination);

        if ($source === '/') {
            throw ValidationException::withMessages(['source' => __('The home page itself cannot be redirected.')]);
        }

        if (! StorefrontRedirect::isValidDestination($destination)) {
            throw ValidationException::withMessages(['destination' => __('Write a path that starts with "/" or a full link that starts with http:// or https://.')]);
        }

        if (str_starts_with(trim($destination), '/') && StorefrontRedirect::normalizeSource($destination) === $source) {
            throw ValidationException::withMessages(['destination' => __('The new address must be different from the old one.')]);
        }

        if (array_key_exists('source', $data)) {
            $this->mustBeFree($redirect, 'source', $source);
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    protected function row(Company $company, array $definition, Model $record): array
    {
        $translatable = method_exists($record, 'translatableFields') ? $record->translatableFields() : [];
        $row = [...$this->companyKeys($company), 'id' => (int) $record->getKey(), 'title' => $this->title($definition, $record)];

        foreach ([...array_keys($definition['fields']), ...($definition['readonly'] ?? [])] as $name) {
            $value = $record->getAttribute($name);
            $row[$name] = $value instanceof \DateTimeInterface ? Carbon::instance($value)->toIso8601String() : $value;

            if (in_array($name, $translatable, true)) {
                $row[$name.'_bn'] = $record->translationFor($name, 'bn');
            }
        }

        if ($definition['title'] !== '' && ! array_key_exists($definition['title'], $row)) {
            $row[$definition['title']] = $record->getAttribute($definition['title']);
        }

        foreach ($definition['pictures'] as $picture) {
            $path = $record->getAttribute($picture);
            $row[$picture] = $path;
            $row[$picture.'_url'] = filled($path) ? $this->pictureUrl((string) $path, $record) : null;
        }

        $row['created_at'] = $record->getAttribute('created_at')?->toIso8601String();
        $row['updated_at'] = $record->getAttribute('updated_at')?->toIso8601String();

        return $row;
    }

    /** A blog post saved without "Published" is a draft the website does not show: the message says so. */
    protected function savedMessage(Model $record, string $saved): string
    {
        if ($record instanceof StorefrontBlogPost && ! $record->is_published) {
            return __('Saved as a draft. The website shows it once "Published" is turned on.');
        }

        return $saved;
    }

    /** @return array<string, mixed> */
    protected function settingsRow(StorefrontSetting $setting): array
    {
        $translatable = $setting->translatableFields();
        $row = [];

        foreach (self::SETTINGS_FIELDS as $name => $field) {
            $value = $setting->getAttribute($name);
            $row[$name] = $field['kind'] === 'bool' ? (bool) $value : $value;

            if (in_array($name, $translatable, true)) {
                $row[$name.'_bn'] = $setting->translationFor($name, 'bn');
            }
        }

        return $row;
    }

    protected function pictureUrl(string $path, Model $record): ?string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return CompanyMedia::publicUrl($path, $record) ?? Storage::disk(CompanyMedia::publicDiskName())->url($path);
    }

    /** @param  array<string, mixed>  $definition */
    protected function title(array $definition, Model $record): string
    {
        $title = trim((string) $record->getAttribute($definition['title']));

        return $title !== '' ? $title : '#'.$record->getKey();
    }

    /** @param  array<string, mixed>  $definition */
    protected function canEdit(array $definition, Model $record): bool
    {
        return $definition['fields'] !== [] && $definition['resource']::canEdit($record);
    }

    /** @param  callable(Company, array<string, mixed>, Model): JsonResponse  $then */
    protected function withRecord(Request $request, string $type, int $companyId, int $id, callable $then): JsonResponse
    {
        $definition = WebsiteContentTypes::find($type);

        if ($definition === null) {
            return $this->notFound();
        }

        return $this->inCompany($request, $companyId, function (Company $company) use ($definition, $id, $then): JsonResponse {
            $record = $definition['model']::query()->whereKey($id)->first();

            return $record === null ? $this->notFound() : $then($company, $definition, $record);
        });
    }

    /** @param  callable(Company): JsonResponse  $then */
    protected function inCompany(Request $request, int $companyId, callable $then): JsonResponse
    {
        $company = $this->staffAccess->companiesFor($this->user($request))
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return $this->notFound();
        }

        return $this->context->within($company, fn (): JsonResponse => $then($company));
    }

    protected function user(Request $request): User
    {
        return $request->attributes->get('mobile_app_user');
    }

    /** @return array{company_id: int, company_name: string} */
    protected function companyKeys(Company $company): array
    {
        return ['company_id' => (int) $company->getKey(), 'company_name' => (string) $company->name];
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    protected function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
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
