<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Services\MobileAppPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The phone tells the ERP its Firebase token (after sign-in and whenever Firebase renews it). */
class PushController extends Controller
{
    public function __construct(protected MobileAppPushService $push) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:4096']]);

        $this->push->register($request->attributes->get('mobile_app_token'), trim($data['token']));

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->push->unregister($request->attributes->get('mobile_app_token'));

        return response()->json(['ok' => true]);
    }
}
