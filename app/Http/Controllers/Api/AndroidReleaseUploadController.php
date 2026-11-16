<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AndroidReleaseService;
use App\Support\AndroidReleaseUploadToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/android-releases: where the CI job hands over a freshly built APK (owner request 2026-11-16). Bearer token =
 * the one a super admin generated on the App releases page (App\Support\AndroidReleaseUploadToken). The build is stored
 * as a draft; nothing reaches the phones until a super admin publishes it.
 */
class AndroidReleaseUploadController extends Controller
{
    public function __invoke(Request $request, AndroidReleaseService $releases): JsonResponse
    {
        if (! AndroidReleaseUploadToken::matches($request->bearerToken())) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $data = $request->validate([
            'apk' => ['required', 'file'],
            'version_code' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'version_name' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'git_commit' => ['nullable', 'string', 'max:64'],
        ]);

        $release = $releases->store(
            (string) $request->file('apk')->getRealPath(),
            (int) $data['version_code'],
            (string) ($data['version_name'] ?? ''),
            $data['notes'] ?? null,
            $data['git_commit'] ?? null,
        );

        return response()->json([
            'id' => $release->getKey(),
            'version_code' => $release->version_code,
            'version_name' => $release->version_name,
            'status' => $release->status,
            'size' => $release->apk_size,
            'sha256' => $release->apk_sha256,
        ], 201);
    }
}
