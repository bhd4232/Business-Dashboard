<?php

namespace App\Ims\Warehouse;

use App\Models\Company;
use App\Models\LcFile;
use App\Models\LcFileAttachment;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Services\CompanyStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores the papers of an import (owner 2026-12-10) in the company's private storage, for the
 * web pages and the mobile app alike: a journey paper on the purchase (LC copy, TT copy, the
 * factory's documents) or a scan on the LC file. PDF, JPG or PNG, up to 10 MB.
 */
class ImportPapers
{
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    /** @var list<string> What the last checked bank copy matched (supplier, PI, amount), for the message. */
    public array $lastMatched = [];

    public function __construct(
        protected CompanyStorageService $storage,
        protected ImportTrackerSync $trackers,
        protected BankCopyCheck $bankCopyCheck,
    ) {}

    /** An uploaded paper of the journey; an LC copy moves the LC file to "LC opened". */
    public function storePurchasePaper(Company $company, ?int $userId, Purchase $purchase, string $kind, string $filename, string $mime, string $bytes, ?string $label = null, ?int $emailAttachmentId = null): PurchaseAttachment
    {
        $ext = $this->check($filename, $bytes);

        if (! array_key_exists($kind, PurchaseAttachment::KINDS)) {
            throw ValidationException::withMessages(['kind' => __('Please choose what this paper is.')]);
        }

        // The bank's LC / TT copy must read like one and name this import (owner 2026-12-13).
        $this->lastMatched = $this->bankCopyCheck->check($company, $purchase, $kind, $ext, $bytes);

        $path = $this->storage->putPrivate($company, 'purchases/'.$purchase->getKey(), Str::uuid()->toString().'.'.$ext, $bytes);

        $attachment = PurchaseAttachment::query()->create([
            'company_id' => $company->getKey(),
            'purchase_id' => $purchase->getKey(),
            'uploaded_by' => $userId,
            'kind' => $kind,
            'label' => filled($label) ? trim((string) $label) : null,
            'filename' => Str::limit(trim($filename) ?: 'paper.'.$ext, 240, ''),
            'mime' => $mime ?: $this->mimeFor($ext),
            'size' => strlen($bytes),
            'path' => $path,
            'email_attachment_id' => $emailAttachmentId,
        ]);

        if ($kind === PurchaseAttachment::KIND_LC_COPY) {
            $this->trackers->afterLcCopy($purchase);
        }

        return $attachment;
    }

    /** A scan on the LC file (the same store the app's LC upload uses). */
    public function storeLcScan(Company $company, ?int $userId, LcFile $file, string $filename, string $mime, string $bytes, ?string $label = null): LcFileAttachment
    {
        $ext = $this->check($filename, $bytes);

        return LcFileAttachment::query()->create([
            'company_id' => $company->getKey(),
            'lc_file_id' => $file->getKey(),
            'uploaded_by' => $userId,
            'label' => filled($label) ? trim((string) $label) : null,
            'filename' => Str::limit(trim($filename) ?: 'lc-paper.'.$ext, 240, ''),
            'mime' => $mime ?: $this->mimeFor($ext),
            'size' => strlen($bytes),
            'path' => $this->storage->putPrivate($company, 'lc-files/'.$file->getKey(), Str::uuid()->toString().'.'.$ext, $bytes),
        ]);
    }

    /** @return array{0: string, 1: string, 2: string} name, mime, bytes of an uploaded file */
    public static function read(UploadedFile $file): array
    {
        return [
            (string) $file->getClientOriginalName(),
            (string) ($file->getMimeType() ?: ''),
            (string) $file->get(),
        ];
    }

    /** @return string the extension, after checking type and size */
    protected function check(string $filename, string $bytes): string
    {
        $ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));

        if (! in_array($ext, self::EXTENSIONS, true)) {
            throw ValidationException::withMessages(['file' => __('Only PDF, JPG and PNG files are allowed.')]);
        }

        if ($bytes === '' || strlen($bytes) > PurchaseAttachment::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => __('Please upload a PDF, JPG or PNG file up to 10 MB.')]);
        }

        return $ext;
    }

    protected function mimeFor(string $ext): string
    {
        return $ext === 'pdf' ? 'application/pdf' : ($ext === 'png' ? 'image/png' : 'image/jpeg');
    }
}
