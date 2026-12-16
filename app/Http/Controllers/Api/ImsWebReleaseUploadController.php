<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImsWebReleaseService;
use App\Support\AndroidReleaseUploadToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/ims-web-releases: where the CI job hands over a fresh build of the IMS app's web version (ZamZam One for
 * iPhone) as a zip (owner 2026-12-16, docs/mobile-app/WEB-IPHONE-PLAN.md Phase 4). Bearer token = the same CI upload
 * token as the Android APK (Settings → App releases, App\Support\AndroidReleaseUploadToken), so CI needs no new secret.
 * The build goes live at /zamzam-one/ at once; phones pick it up on their next open.
 */
class ImsWebReleaseUploadController extends Controller
{
    public function __invoke(Request $request, ImsWebReleaseService $releases): JsonResponse
    {
        if (! AndroidReleaseUploadToken::matches($request->bearerToken())) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $data = $request->validate([
            'bundle' => ['required', 'file'],
            'build_number' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'git_commit' => ['nullable', 'string', 'max:64'],
        ]);

        $release = $releases->store(
            (string) $request->file('bundle')->getRealPath(),
            (int) $data['build_number'],
            $data['notes'] ?? null,
            $data['git_commit'] ?? null,
        );

        return response()->json([
            'id' => $release->getKey(),
            'build_number' => $release->build_number,
            'version' => $release->version,
            'status' => $release->status,
            'files' => $release->file_count,
            'size' => $release->total_size,
            'sha256' => $release->bundle_sha256,
        ], 201);
    }
}
