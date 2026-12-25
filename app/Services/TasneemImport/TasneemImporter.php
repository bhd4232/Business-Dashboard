<?php

namespace App\Services\TasneemImport;

use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * One kind of row of the Tasneem Knit website, brought into the ERP. Uses the Noor Solar import's shared pieces
 * (savepoint per row, Bangla columns into `translations`, file copying) and adds what the Tasneem export needs.
 */
abstract class TasneemImporter extends Importer
{
    /** The export of this run (the context holds it as the shared ExportSource). */
    protected function export(ImportContext $context): TasneemExportFile
    {
        /** @var TasneemExportFile $export */
        $export = $context->export;

        return $export;
    }

    /**
     * A picture or video of the old website, copied into the company's public storage (see
     * ImportContext::copyPublicFile). A full link to the old website itself counts as that file's path; when the
     * export does not hold that file, the link is kept as it is.
     */
    protected function copy(ImportContext $context, mixed $url, string $area): ?string
    {
        $url = is_string($url) ? trim($url) : '';

        if ($url === '') {
            return null;
        }

        $path = TasneemExportFile::sitePath($url);

        if ($path !== $url && $context->export->file($path) === null) {
            return $url;
        }

        return $context->copyPublicFile($path, $area, $this->entity());
    }

    /** Whether an address is a file of the old website (a path, or a full link to the website itself). */
    protected function isSiteFile(mixed $url): bool
    {
        return is_string($url) && str_starts_with(TasneemExportFile::sitePath(trim($url)), '/');
    }

    /**
     * A JSON column as the website stored it: Prisma returns a list, but an old row may hold the JSON text.
     *
     * @return list<mixed>
     */
    protected function list(mixed $value): array
    {
        if (is_string($value) && trim($value) !== '') {
            $value = json_decode($value, true);
        }

        return is_array($value) ? array_values($value) : [];
    }

    /** A list of texts, trimmed, the empty ones left out. @return list<string> */
    protected function texts(mixed $value): array
    {
        return array_values(array_filter(
            array_map(fn ($item): string => is_scalar($item) ? trim((string) $item) : '', $this->list($value)),
            fn (string $item): bool => $item !== '',
        ));
    }

    protected function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** "Bangla only where there is Bangla": field => {bn: text}, for values already worked out. @param array<string, ?string> $values */
    protected function bangla(array $values): ?array
    {
        $translations = [];

        foreach ($values as $field => $text) {
            $text = trim((string) $text);

            if ($text !== '') {
                $translations[$field] = ['bn' => $text];
            }
        }

        return $translations === [] ? null : $translations;
    }
}
