<?php

namespace App\Services;

use App\Models\LcFile;
use App\Models\Purchase;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves the Trade Portal's LC file form (docs/tasneem-samples/PLAN.md §3.2).
 * One form, three owners: the LC / PI / CI numbers and dates, ports, delivery
 * terms and country of origin are the purchase's (the ERP's PI / CI / PL use
 * them too); the supplier's address and contacts are the supplier's; the rest
 * is the LC file's. Each is written to its own record, so nothing is kept twice.
 */
class LcFileService
{
    /** The form fields that belong to the purchase. */
    public const PURCHASE_FIELDS = [
        'pi_number', 'pi_date', 'lc_number', 'lc_date', 'ci_number', 'ci_date',
        'delivery_terms', 'port_of_loading', 'port_of_discharge', 'country_of_origin',
    ];

    /** Form field => supplier column. */
    public const SUPPLIER_FIELDS = [
        'supplier_company_name' => 'company_name',
        'supplier_address' => 'address',
        'supplier_country' => 'country',
        'supplier_phone' => 'phone',
        'supplier_email' => 'email',
    ];

    /**
     * The LC file form's fields and their checks, as the web form (LcFileResource::form())
     * sets them: the app's Manager portal checks a form with these before save(). The
     * purchase is chosen only when the file is new.
     *
     * @return array<string, list<mixed>>
     */
    public static function formRules(bool $creating): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $long = ['nullable', 'string', 'max:5000'];
        $date = ['nullable', 'date'];
        $amount = ['nullable', 'numeric', 'min:0'];

        return [
            ...($creating ? ['purchase_id' => ['required', 'integer']] : []),
            // Purchase and PI
            'pi_number' => $text, 'pi_date' => $date, 'lc_value_usd' => $amount, 'delivery_terms' => $text,
            'goods_description' => $long, 'goods_used' => ['nullable', 'boolean'], 'country_of_origin' => $text,
            // Supplier
            'supplier_company_name' => $text, 'supplier_country' => $text, 'supplier_address' => $long,
            'supplier_phone' => $text, 'supplier_email' => ['nullable', 'email', 'max:255'],
            // LC and bank
            'lc_number' => $text, 'lc_date' => $date, 'lc_bank' => $long, 'lc_account_name' => $text, 'lc_account_number' => $text,
            'margin_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'margin_amount_bdt' => $amount,
            'opening_letter_date' => $date, 'bank_branch' => $text, 'bank_bin' => $text,
            // Insurance and inspection
            'insurer_name' => $text, 'insurer_address' => $long, 'cover_note_number' => $text, 'cover_note_date' => $date,
            'psi_agency' => $text, 'psi_date' => $date,
            // Shipment
            'port_of_loading' => $text, 'port_of_shipment' => $text, 'port_of_discharge' => $text, 'place_of_delivery' => $text,
            'carrier' => $text, 'vessel_name' => $text, 'etd' => $date, 'eta' => $date, 'bl_number' => $text, 'bl_date' => $date,
            'container_number' => $text, 'seal_number' => $text, 'total_packages' => $text,
            'net_weight_kg' => $amount, 'gross_weight_kg' => $amount, 'cbm' => $amount,
            // Shipping papers
            'ci_number' => $text, 'ci_date' => $date, 'certificate_date' => $date, 'shipment_advice_date' => $date, 'drl_date' => $date,
            'note' => $long,
            // Where it stands
            'stage' => ['required', 'string', Rule::in(array_keys(LcFile::STAGES))],
            'doc_status' => ['required', 'string', Rule::in(array_keys(LcFile::DOC_STATUSES))],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function save(?LcFile $file, array $data): LcFile
    {
        return DB::transaction(function () use ($file, $data): LcFile {
            $purchase = $file?->purchase ?? Purchase::query()->find($data['purchase_id'] ?? null);

            if (! $purchase) {
                throw ValidationException::withMessages(['purchase_id' => __('Choose the purchase (PI) this LC is for.')]);
            }

            if (! $file && $purchase->lcFile()->exists()) {
                throw ValidationException::withMessages(['purchase_id' => __('This purchase already has an LC file.')]);
            }

            $purchase->update(array_map(fn ($value) => blank($value) ? null : $value, array_intersect_key($data, array_flip(self::PURCHASE_FIELDS))));

            if ($purchase->supplier) {
                $supplierData = [];

                foreach (self::SUPPLIER_FIELDS as $field => $column) {
                    if (array_key_exists($field, $data)) {
                        $supplierData[$column] = blank($data[$field]) ? null : $data[$field];
                    }
                }

                $purchase->supplier->update($supplierData);
            }

            $fileData = array_intersect_key($data, array_flip((new LcFile)->getFillable()));
            unset($fileData['company_id'], $fileData['purchase_id']);
            $fileData = array_map(fn ($value) => $value === '' ? null : $value, $fileData);

            $file ??= new LcFile(['purchase_id' => $purchase->getKey()]);
            $file->fill($fileData);
            $file->stage ??= array_key_first(LcFile::STAGES);
            $file->doc_status ??= array_key_first(LcFile::DOC_STATUSES);
            $file->save();

            return $file->refresh();
        });
    }

    /** Moves the file to its next stage; nothing after the last one. */
    public function nextStage(LcFile $file): void
    {
        $next = $file->nextStage();

        if ($next !== null) {
            $file->update(['stage' => $next]);
        }
    }

    /**
     * The form's values of an existing file: its own, its purchase's and its supplier's.
     *
     * @return array<string, mixed>
     */
    public function formData(LcFile $file): array
    {
        $purchase = $file->purchase;
        $data = [...$file->attributesToArray(), ...$purchase?->only(self::PURCHASE_FIELDS) ?? []];

        foreach (['pi_date', 'lc_date', 'ci_date'] as $date) {
            $data[$date] = $purchase?->{$date}?->toDateString();
        }

        foreach ($file->getCasts() as $column => $cast) {
            if ($cast === 'date') {
                $data[$column] = $file->{$column}?->toDateString();
            }
        }

        foreach (self::SUPPLIER_FIELDS as $field => $column) {
            $data[$field] = $purchase?->supplier?->{$column};
        }

        return $data;
    }

    /**
     * One of the five import papers (LcFile::DOCUMENTS) as an A4 PDF, with the samples'
     * English wording, filled from the file, its purchase, the supplier and the business
     * profile: the web Trade page (TradeLcDocumentController) and the app print the same.
     * The caller checks LcFile::missingFor() first.
     *
     * @return array{0: string, 1: string} the PDF bytes and its file name
     */
    public function paperPdf(LcFile $file, string $document): array
    {
        $file->loadMissing(['purchase.supplier', 'purchase.company', 'purchase.items.product']);
        $purchase = $file->purchase;
        $company = $purchase->company;
        $settings = app(CompanySettingsService::class);
        $previousLocale = app()->getLocale();
        app()->setLocale('en');

        try {
            $bytes = Pdf::loadView('trade.lc.'.$document, [
                'file' => $file,
                'purchase' => $purchase,
                'supplier' => $purchase->supplier,
                'company' => $company,
                'letterheadPath' => $settings->documentImagePath($company?->letterhead_path, $company),
                'signaturePath' => $settings->documentImagePath($company?->signature_path, $company),
                'supplierSignaturePath' => $settings->documentImagePath($purchase->supplier?->signature_path, $company),
            ])->setPaper('a4')->output();
        } finally {
            app()->setLocale($previousLocale);
        }

        return [$bytes, Str::slug(LcFile::DOCUMENTS[$document].' '.($purchase->lc_number ?: $purchase->purchase_number)).'.pdf'];
    }
}
