<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Downloads the Alibaba/1688 browser-extension folder as a zip, so the owner
 * can install it without cloning the repository. The zip is built on demand
 * from browser-extension/ and removed after the response is sent.
 */
class SupplierImportExtensionDownloadController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        abort_unless(Auth::user()?->can('viewAny', Purchase::class), 403);

        $source = base_path('browser-extension');

        abort_unless(is_dir($source), 404);

        $temp = tempnam(sys_get_temp_dir(), 'supplier-import-extension-');
        $zip = new ZipArchive;

        abort_unless($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 500);

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
            $zip->addFile($file->getPathname(), 'browser-extension/'.$relative);
        }

        $zip->close();

        return response()->streamDownload(function () use ($temp): void {
            readfile($temp);
            @unlink($temp);
        }, 'zamzam-purchase-import-extension.zip', [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="zamzam-purchase-import-extension.zip"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }
}
