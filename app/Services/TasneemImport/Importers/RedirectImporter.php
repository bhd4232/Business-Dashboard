<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontBlogPost;
use App\Models\StorefrontRedirect;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemExportFile;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The address redirects. The 301s the website applied from its code (`hardcodedRedirects`, proxy.ts) come in active
 * and permanent. The old admin's RedirectRule table was never applied by the website, so its rows come in switched
 * off, for staff to check first. A redirect is remembered by its old address; one already here (Trash counts) is kept.
 * The website applied each code redirect also under /en and /bn: the ERP keeps the path, the website adds the language.
 * A blog post's Bangla address (`slug_bn`, the link the website's Bangla blog list used) becomes an active 301 to the
 * post's one address here, so those links keep working.
 */
class RedirectImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'redirect';
    }

    public function run(ImportContext $context): void
    {
        $export = $this->export($context);
        $inactive = 0;

        foreach ($export->items('hardcodedRedirects') as $row) {
            $this->import($context, $row['source'] ?? null, $row['destination'] ?? null, (int) ($row['status'] ?? 301) !== 302 && (int) ($row['status'] ?? 301) !== 307, null, true);
        }

        foreach ($export->rows('RedirectRule') as $row) {
            if ($this->import($context, $row['source'] ?? null, $row['destination'] ?? null, (bool) ($row['permanent'] ?? true), $this->text($row['reason'] ?? null, 255), false)) {
                $inactive++;
            }
        }

        $this->banglaBlogAddresses($context, $export);

        if ($inactive > 0) {
            $context->report->note($this->entity(), __(':count redirects of the old admin\'s list were never applied by the website: they come in switched off, check and switch them on.', ['count' => $inactive]));
        }
    }

    /** @return bool whether a redirect was made */
    private function import(ImportContext $context, mixed $source, mixed $destination, bool $permanent, ?string $reason, bool $active): bool
    {
        $source = is_string($source) ? StorefrontRedirect::normalizeSource($source) : '';
        $destination = is_string($destination) ? trim($destination) : '';

        if ($source === '' || $source === '/') {
            return false;
        }

        if ($context->known($this->entity(), $this->sourceId($source)) !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return false;
        }

        if (! StorefrontRedirect::isValidDestination($destination)) {
            $context->report->count($this->entity(), ImportReport::SKIPPED);
            $context->report->note($this->entity(), __('Redirect ":source" points to ":destination", which is not a path or a web address: not imported.', ['source' => $source, 'destination' => Str::limit($destination, 80)]));

            return false;
        }

        $present = StorefrontRedirect::query()->withTrashed()->where('source', $source)->first();

        if ($present !== null) {
            $context->remember($this->entity(), $this->sourceId($source), $present);
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return false;
        }

        return $this->create($context, $this->sourceId($source), fn (): StorefrontRedirect => StorefrontRedirect::query()->create([
            'source' => Str::limit($source, 300, ''),
            'destination' => Str::limit($destination, 500, ''),
            'is_permanent' => $permanent,
            'reason' => $reason,
            'is_active' => $active,
        ])) !== null;
    }

    /** /blog/<slug_bn> → /blog/<the post's address here>, for every post (database and code) with its own Bangla address. */
    private function banglaBlogAddresses(ImportContext $context, TasneemExportFile $export): void
    {
        foreach (array_merge($export->rows('BlogPost'), $export->items('staticBlogPosts')) as $row) {
            $title = trim((string) ($row['title_en'] ?? '')) ?: trim((string) ($row['title_bn'] ?? ''));
            $slug = StorefrontBlogPost::normalizeSlug((string) (($row['slug_en'] ?? '') ?: $title));
            $bangla = trim((string) ($row['slug_bn'] ?? ''), " /\t\n");

            if ($slug === '' || $bangla === '' || $bangla === $slug) {
                continue;
            }

            $this->import($context, '/blog/'.$bangla, '/blog/'.$slug, true, __('Bangla address of the old blog post'), true);
        }
    }

    /** The old address as import_records holds it (at most 120 characters; a longer one by its hash). */
    private function sourceId(string $source): string
    {
        return mb_strlen($source) <= 120 ? $source : 'sha1-'.sha1($source);
    }
}
