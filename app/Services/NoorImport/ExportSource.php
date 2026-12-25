<?php

namespace App\Services\NoorImport;

/**
 * An export folder a website's scripts/export-for-erp.ts wrote, as the shared import pieces (ImportContext, the
 * importers' file copying) read it. The Noor Solar export (ExportFile) and the Tasneem Knit export
 * (App\Services\TasneemImport\TasneemExportFile) each implement it; their own extra parts stay on their own class.
 */
interface ExportSource
{
    /** Whether the customer accounts, with their password hashes, were exported. */
    public function withAccounts(): bool;

    public function hasTable(string $table): bool;

    /** @return list<array<string, mixed>> */
    public function rows(string $table): array;

    /**
     * The bytes of a file the rows point to (for example "/uploads/blog/x.jpg"), or null when the export does not
     * have it.
     *
     * @return array{bytes: string, contentType: string}|null
     */
    public function file(string $url): ?array;
}
