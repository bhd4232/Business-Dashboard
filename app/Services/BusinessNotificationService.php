<?php

namespace App\Services;

use App\Models\Company;
use App\Models\PushDevice;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Support\FirebasePushResult;
use App\Support\NotificationActionUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dispatches real-time business-event notifications (new order, order
 * status change, new staff, company events) to the right users -- both as
 * an in-app/bell record (Laravel's standard `notifications` table) and as
 * an OS-level push (Android + desktop browser) via the existing
 * FirebaseHttpV1Sender.
 *
 * Two entry points, matching the owner's explicit rules:
 * - notifyCompany(): scoped to one company's users, further gated by a
 *   permission (e.g. `notifications.orders`) so a user without that
 *   permission never receives the alert. Super admins are included even
 *   when they have no companies pivot row, because they can open every
 *   company by definition; without this the owner only ever received the
 *   one company they happened to be attached to.
 * - notifySuperAdmins(): global, unconditional for every active
 *   `role = 'super_admin'` user (e.g. "a new company was created") -- no
 *   permission check, since only super admins should ever see this class
 *   of event in the first place.
 */
class BusinessNotificationService
{
    public function __construct(
        protected FirebaseHttpV1Sender $firebase,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyCompany(
        Company $company,
        string $alertKind,
        string $permission,
        string $title,
        string $body,
        array $data = [],
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?\Closure $only = null,
    ): void {
        $recipients = User::query()
            ->where('is_active', true)
            ->where(function (Builder $query) use ($company): void {
                $query
                    ->whereHas('companies', fn (Builder $query) => $query->whereKey($company->getKey()))
                    ->orWhere('role', 'super_admin');
            })
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission($permission))
            // An extra rule from the caller, e.g. "may open this email mailbox" (owner request 2026-11-19).
            ->filter(fn (User $user): bool => $only === null || $only($user))
            ->values();

        $this->dispatch(
            $recipients,
            $alertKind,
            $title,
            $body,
            [...$data, 'company_id' => (string) $company->getKey()],
            $actionUrl,
            $actionLabel,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifySuperAdmins(
        string $alertKind,
        string $title,
        string $body,
        array $data = [],
        ?string $actionUrl = null,
        ?string $actionLabel = null,
    ): void {
        $recipients = User::query()
            ->where('role', 'super_admin')
            ->where('is_active', true)
            ->get();

        $this->dispatch($recipients, $alertKind, $title, $body, $data, $actionUrl, $actionLabel);
    }

    /**
     * Notifies exactly one user (e.g. the staff member assigned to a lead),
     * unconditionally -- no permission check, since the caller already
     * decided this specific user should hear about it.
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(
        User $user,
        string $alertKind,
        string $title,
        string $body,
        array $data = [],
        ?string $actionUrl = null,
        ?string $actionLabel = null,
    ): void {
        if (! $user->is_active) {
            return;
        }

        // Queue/command callers run outside a web request, so they pass
        // company_id explicitly. For the remaining callers the current
        // company is the correct owner of the alert.
        if (! array_key_exists('company_id', $data)) {
            $companyId = app(CompanyContext::class)->id();

            if ($companyId !== null) {
                $data['company_id'] = (string) $companyId;
            }
        }

        $this->dispatch(new Collection([$user]), $alertKind, $title, $body, $data, $actionUrl, $actionLabel);
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array<string, mixed>  $data
     */
    protected function dispatch(
        Collection $recipients,
        string $alertKind,
        string $title,
        string $body,
        array $data,
        ?string $actionUrl,
        ?string $actionLabel,
    ): void {
        $firebaseReady = $this->firebase->isConfigured();

        // Store and send only the host-independent path. Absolute URLs are
        // what made Capacitor open the system browser.
        $actionUrl = NotificationActionUrl::relative($actionUrl);

        foreach ($recipients as $user) {
            $user->notify(new BusinessAlert($alertKind, $title, $body, $data, $actionUrl, $actionLabel));

            // The IMS app (its own sign-ins and tokens), whatever the ERP app's own devices do.
            app(MobileAppPushService::class)->toUser($user, $title, $body, ['route' => 'notifications', 'alert_kind' => $alertKind]);

            if (! $firebaseReady) {
                continue;
            }

            $devices = $user->pushDevices()->where('is_active', true)->get();

            foreach ($devices as $device) {
                if (! $this->appWantsAlert($device, $devices, $alertKind)) {
                    continue;
                }

                $this->sendToDevice($device, $alertKind, $title, $body, $data, $actionUrl);
            }
        }
    }

    /**
     * Which app gets which alert. ZamZam Mail gets email alerts only. The ERP app gets everything, except that a
     * person who also has ZamZam Mail gets new-mail alerts there alone, so one email is not announced twice.
     *
     * @param  Collection<int, PushDevice>  $devices  The user's active devices.
     */
    protected function appWantsAlert(PushDevice $device, Collection $devices, string $alertKind): bool
    {
        $isMailAlert = in_array($alertKind, PushDevice::MAIL_APP_ALERT_KINDS, true);

        if ($device->app === PushDevice::APP_MAIL) {
            return $isMailAlert;
        }

        return ! ($isMailAlert && $devices->contains('app', PushDevice::APP_MAIL));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function sendToDevice(
        PushDevice $device,
        string $alertKind,
        string $title,
        string $body,
        array $data,
        ?string $actionUrl,
    ): void {
        $payload = [
            'kind' => 'business-alert',
            'alert_kind' => $alertKind,
            ...$data,
        ];

        try {
            $pushActionUrl = $this->pushActionUrl($data, $actionUrl, (string) $device->platform);
        } catch (Throwable) {
            // A missing/invalid APP_KEY must never stop the alert itself.
            $pushActionUrl = $actionUrl;
        }

        if (filled($pushActionUrl)) {
            $payload['action_url'] = $pushActionUrl;
        }

        try {
            $result = $this->firebase->send(
                (string) $device->token,
                $title,
                $body,
                $payload,
                channelId: 'business-alerts',
            );
        } catch (Throwable $exception) {
            $result = FirebasePushResult::failed(
                'FIREBASE_SEND_EXCEPTION',
                $exception->getMessage(),
            );
        }

        if ($result->isStale()) {
            // Same semantics as AppUpdatePushService's stale branch -- a
            // dead/unregistered token is deactivated immediately. Business
            // alerts are one-shot events, not retried deployments, so no
            // delivery-tracking table is needed here.
            PushDevice::query()
                ->whereKey($device->getKey())
                ->update([
                    'is_active' => false,
                    'disabled_at' => now(),
                    'last_error_code' => $result->errorCode,
                    'last_error_at' => now(),
                    'updated_at' => now(),
                ]);

            return;
        }

        if (! $result->wasSent()) {
            Log::warning('Business alert push delivery failed.', [
                'push_device_id' => $device->getKey(),
                'alert_kind' => $alertKind,
                'error_code' => $result->errorCode,
            ]);
        }
    }

    /**
     * Android keeps the relative path so the Capacitor WebView resolves it
     * on app.zamzamint.com and never hands it to the system browser.
     *
     * When the alert belongs to a company, tapping it first switches that
     * app/browser session to the company before opening the record; without
     * this an order from company B opened while the session was on company
     * A would 404 against CompanyScope.
     *
     * Web push gets the canonical admin origin, because its service worker
     * may have been registered on a storefront host.
     *
     * @param  array<string, mixed>  $data
     */
    protected function pushActionUrl(array $data, ?string $actionUrl, string $platform): ?string
    {
        $path = NotificationActionUrl::relative($actionUrl);

        if (blank($path)) {
            return null;
        }

        if (! str_starts_with($path, '/admin')) {
            return $path;
        }

        $companyId = $data['company_id'] ?? null;

        if (is_numeric($companyId)) {
            $token = Crypt::encryptString(json_encode([
                'company' => (int) $companyId,
                'to' => $path,
                'expires_at' => now()->addDays(30)->timestamp,
            ]));

            $path = '/admin/notifications/open?token='.urlencode($token);
        }

        return $platform === 'web'
            ? NotificationActionUrl::forWeb($path)
            : $path;
    }
}
