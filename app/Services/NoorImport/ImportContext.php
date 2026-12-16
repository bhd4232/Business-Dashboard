<?php

namespace App\Services\NoorImport;

use App\Models\Company;
use App\Models\ImportRecord;
use App\Services\CompanyStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What every importer of one run shares: the company, the export, the report, the owner's confirmations and the files.
 *
 * Shared by the Noor Solar import and the Tasneem Knit import (`tasneem:import`): `$source` is what `import_records`
 * remembers the rows under ("noor-solar" unless another import says otherwise), so the two never see each other's rows.
 */
final class ImportContext
{
    public const SOURCE = 'noor-solar';

    /**
     * @param  ExportFile|ExportSource  $export  the Noor Solar importers read ExportFile's own parts too
     * @param  array<string, array<string, mixed>>  $confirmations  entity => source id => true, or {confirm: true}
     */
    public function __construct(
        public readonly Company $company,
        public readonly ExportSource $export,
        public readonly ImportReport $report,
        public readonly bool $dryRun,
        private readonly array $confirmations,
        private readonly CompanyStorageService $storage,
        public readonly string $source = self::SOURCE,
        /** Run options of one import, for example `mailbox` (Noor Solar `--mailbox=`). @var array<string, mixed> */
        public readonly array $options = [],
    ) {}

    /** Whether the owner confirmed this row (or the whole kind of row with "*"). */
    public function confirmed(string $entity, string $sourceId): bool
    {
        $own = $this->confirmations[$entity] ?? [];

        foreach ([$sourceId, '*'] as $key) {
            $value = $own[$key] ?? null;

            if ($value === true || (is_array($value) && ($value['confirm'] ?? false) === true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A value the owner wrote next to "confirm" in the review file for this row (or for "*"), for example the status a
     * closed quotation request is to get. The row's own value wins over the one of "*".
     */
    public function choice(string $entity, string $sourceId, string $key): mixed
    {
        $own = $this->confirmations[$entity] ?? [];

        foreach ([$sourceId, '*'] as $row) {
            $value = $own[$row] ?? null;

            if (is_array($value) && array_key_exists($key, $value) && $value[$key] !== null && $value[$key] !== '') {
                return $value[$key];
            }
        }

        return null;
    }

    /** The record an earlier run already made from this row, if there is one. */
    public function known(string $entity, string $sourceId): ?ImportRecord
    {
        return ImportRecord::query()
            ->where('source', $this->source)
            ->where('entity', $entity)
            ->where('source_id', $sourceId)
            ->first();
    }

    public function remember(string $entity, string $sourceId, Model $record): void
    {
        ImportRecord::query()->updateOrCreate(
            ['source' => $this->source, 'entity' => $entity, 'source_id' => $sourceId],
            ['record_type' => $record::class, 'record_id' => $record->getKey()],
        );
    }

    /**
     * A file a buyer sent with a quotation request: copied to the company's PRIVATE storage (never a public address),
     * returning its new path, or null when the export does not hold the file (the caller notes it). A dry run
     * copies nothing.
     */
    public function copyPrivateFile(?string $url, string $area, string $entity): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $file = $this->export->file($url);

        if ($file === null) {
            $this->report->note($entity, __('File not in the export, left out: :url', ['url' => $url]));

            return null;
        }

        $this->report->file();

        if ($this->dryRun) {
            return 'dry-run/'.basename($url);
        }

        return $this->storage->putPrivate($this->company, $area, Str::uuid()->toString().'.bin', $file['bytes']);
    }

    /**
     * The value to store for a picture the old row pointed to. A full web address stays as it is. A path of the old
     * website ("/uploads/blog/x.jpg") is copied into the company's public storage and its new path returned; one the
     * export does not hold is noted and left empty. A dry run copies nothing.
     */
    public function copyPublicFile(?string $url, string $area, string $entity): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        $file = $this->export->file($url);

        if ($file === null) {
            $this->report->note($entity, __('File not in the export, left empty: :url', ['url' => $url]));

            return null;
        }

        $this->report->file();

        if ($this->dryRun) {
            return 'dry-run/'.basename($url);
        }

        $name = Str::limit(preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($url)) ?: 'file', 80, '');

        return $this->storage->putPublic($this->company, $area, Str::uuid()->toString().'-'.$name, $file['bytes']);
    }
}
