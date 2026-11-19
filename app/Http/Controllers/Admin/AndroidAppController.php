<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AndroidRelease;
use App\Services\AndroidReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the Android app and the "App update" page ask the ERP (owner request 2026-11-16): which build is the latest, and
 * the APK itself.
 */
class AndroidAppController extends Controller
{
    /** GET /admin/android-app-info?installed=<versionCode> (signed-in staff). */
    public function latest(Request $request, AndroidReleaseService $releases): JsonResponse
    {
        $installed = $request->query('installed');

        return response()->json($releases->infoFor(is_numeric($installed) ? (int) $installed : null))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * GET /android-app/download/{release} (signed link, valid for minutes). The link is made only for a signed-in user
     * (the info endpoint above, or a super admin on the App releases page); the app's own downloader then fetches it
     * without the WebView's cookies.
     */
    public function download(AndroidRelease $release): StreamedResponse
    {
        abort_unless($release->fileExists(), 404);

        return \Illuminate\Support\Facades\Storage::disk(AndroidRelease::DISK)->download(
            $release->apk_path,
            "zamzam-erp-{$release->version_code}.apk",
            [
                'Content-Type' => 'application/vnd.android.package-archive',
                'Content-Length' => (string) $release->apk_size,
                'X-Content-SHA256' => $release->apk_sha256,
                'Cache-Control' => 'private, no-store',
            ],
        );
    }
}
