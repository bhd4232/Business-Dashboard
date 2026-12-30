<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Customer;
use App\Models\DatabaseNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The bell of the reseller portal (ResellerNotificationService::sendInApp()). Read by the person signed in, as there:
 * the messages are about the owner's money, so a staff login has none of them.
 */
class AlertController extends ResellerApiController
{
    private const PER_PAGE = 20;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $page = $this->login($request)->notifications()->paginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $alert): array => [
                'id' => (string) $alert->getKey(),
                'event' => data_get($alert->data, 'viewData.event'),
                'title' => (string) data_get($alert->data, 'title'),
                'text' => (string) data_get($alert->data, 'body'),
                'date' => $alert->created_at?->toIso8601String(),
                'read' => $alert->read_at !== null,
            ])->all(),
            'unread' => $this->login($request)->unreadNotifications()->count(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $this->login($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    protected function login(Request $request): Customer
    {
        return $request->attributes->get('reseller_login');
    }
}
