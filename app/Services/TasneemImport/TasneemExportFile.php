<?php

namespace App\Services\TasneemImport;

use App\Services\NoorImport\ExportSource;
use InvalidArgumentException;

/**
 * The folder the Tasneem Knit website's scripts/export-for-erp.ts wrote (format: docs/erp-export-format.md of the
 * website repository): `tasneem-export.json` (the database tables, the content the public pages read from the code,
 * and the list of files) and `files/` (the pictures, videos and documents the rows point to). Only read here.
 */
final class TasneemExportFile implements ExportSource
{
    public const FORMAT = 'tasneem-knit-export';

    public const VERSION = 1;

    public const FILE_NAME = 'tasneem-export.json';

    /** The own addresses of the old website: a full link to one of its files counts as that file's path. */
    public const SITE_HOSTS = ['tasneemknitindustry.com', 'www.tasneemknitindustry.com'];

    /** @param array<string, mixed> $document */
    private function __construct(private readonly array $document, private readonly string $directory) {}

    /** @param  string  $path  the export folder, or the tasneem-export.json inside it */
    public static function open(string $path): self
    {
        $file = is_dir($path) ? rtrim($path, '/\\').DIRECTORY_SEPARATOR.self::FILE_NAME : $path;

        if (! is_file($file) || ! is_readable($file)) {
            throw new InvalidArgumentException(__('No tasneem-export.json at :path.', ['path' => $path]));
        }

        $document = json_decode((string) file_get_contents($file), true);

        if (! is_array($document) || ($document['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException(__('This is not a Tasneem Knit export file.'));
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

    public function withAccounts(): bool
    {
        return (bool) ($this->document['withAccounts'] ?? false);
    }

    /** The export was made with --static-only: no database was read, so the tables are empty. */
    public function staticOnly(): bool
    {
        return (bool) ($this->document['staticOnly'] ?? false);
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
     * A list of the hardcoded content (staticMachines, staticCategories, staticBlogPosts, staticVerifiedReviews,
     * gallerySeed, managementTeam, hardcodedRedirects).
     *
     * @return list<array<string, mixed>>
     */
    public function items(string $key): array
    {
        $items = $this->document[$key] ?? [];

        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * An object of the hardcoded content (companyInfo, faq, portalContent, blogCovers).
     *
     * @return array<string, mixed>
     */
    public function section(string $key): array
    {
        $section = $this->document[$key] ?? [];

        return is_array($section) ? $section : [];
    }

    /** @return list<string> the addresses the rows point to that the export script found nowhere */
    public function missingFiles(): array
    {
        return array_values(array_filter($this->document['missingFiles'] ?? [], 'is_string'));
    }

    /**
     * The path of the old website a full link to the website itself points to ("https://tasneemknitindustry.com/images/a.jpg"
     * → "/images/a.jpg"; the export holds such files under their path), or the address unchanged.
     */
    public static function sitePath(string $url): string
    {
        $url = trim($url);

        if (preg_match('#^https?://#i', $url) !== 1) {
            return $url;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        return in_array($host, self::SITE_HOSTS, true) && $path !== '' ? $path : $url;
    }

    /**
     * @return array{bytes: string, contentType: string}|null
     */
    public function file(string $url): ?array
    {
        $entry = $this->document['files'][self::sitePath($url)] ?? null;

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
