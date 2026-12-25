<?php

namespace App\Services\NoorImport;

use InvalidArgumentException;

/**
 * The folder the website's scripts/export-for-erp.ts wrote: `noor-export.json` (every table the ERP takes, as the
 * website's database returned it) and `files/` (the pictures and documents the rows point to). Only read here.
 */
final class ExportFile implements ExportSource
{
    public const FORMAT = 'noor-solar-export';

    public const VERSION = 1;

    /** @param array<string, mixed> $document */
    private function __construct(private readonly array $document, private readonly string $directory) {}

    /** @param  string  $path  the export folder, or the noor-export.json inside it */
    public static function open(string $path): self
    {
        $file = is_dir($path) ? rtrim($path, '/\\').DIRECTORY_SEPARATOR.'noor-export.json' : $path;

        if (! is_file($file) || ! is_readable($file)) {
            throw new InvalidArgumentException(__('No noor-export.json at :path.', ['path' => $path]));
        }

        $document = json_decode((string) file_get_contents($file), true);

        if (! is_array($document) || ($document['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException(__('This is not a Noor Solar export file.'));
        }

        if ((int) ($document['version'] ?? 0) !== self::VERSION) {
            throw new InvalidArgumentException(__('This export has version :version; this ERP reads version :expected. Export again with the current script.', [
                'version' => (string) ($document['version'] ?? '?'),
                'expected' => (string) self::VERSION,
            ]));
        }

        if (! is_array($document['tables'] ?? null)) {
            throw new InvalidArgumentException(__('The export has no tables.'));
        }

        return new self($document, dirname($file));
    }

    public function exportedAt(): ?string
    {
        return $this->document['exportedAt'] ?? null;
    }

    /** Whether the customer accounts, with their password hashes, were exported. */
    public function withAccounts(): bool
    {
        return (bool) ($this->document['withAccounts'] ?? false);
    }

    public function hasTable(string $table): bool
    {
        return is_array($this->document['tables'][$table] ?? null);
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $table): array
    {
        return array_values(array_filter($this->document['tables'][$table] ?? [], 'is_array'));
    }

    /**
     * The article files of articles/queue (the daily workflow's queue), as the website had them.
     *
     * @return list<array<string, mixed>>
     */
    public function queuedArticles(): array
    {
        return array_values(array_filter($this->document['queuedArticles'] ?? [], 'is_array'));
    }

    /**
     * The bytes of a file the rows point to (for example "/uploads/blog/x.jpg"), or null when the export does not
     * have it.
     *
     * @return array{bytes: string, contentType: string}|null
     */
    public function file(string $url): ?array
    {
        $entry = $this->document['files'][$url] ?? null;

        if (! is_array($entry) || ! is_string($entry['file'] ?? null)) {
            return null;
        }

        // The entry names a file inside the export folder, nothing outside it.
        $relative = $entry['file'];

        if (str_contains($relative, '..') || str_starts_with($relative, '/') || str_contains($relative, '\\')) {
            return null;
        }

        $path = $this->directory.DIRECTORY_SEPARATOR.$relative;

        if (! is_file($path)) {
            return null;
        }

        return ['bytes' => (string) file_get_contents($path), 'contentType' => (string) ($entry['contentType'] ?? 'application/octet-stream')];
    }
}
