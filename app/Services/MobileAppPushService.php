<?php

namespace App\Services;

use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push notifications to the IMS Android app through the ERP's Firebase sender
 * (the same Firebase project as the ERP app, set in Settings -> Push Notifications).
 * A phone gets a push only while its sign-in is alive and has registered a token;
 * a dead token is dropped at once. Never throws: news must not break the work it reports.
 */
class MobileAppPushService
{
    public const CHANNEL = 'ims-news';

    public function __construct(protected FirebaseHttpV1Sender $firebase) {}

    /** Remembers the phone's token for this sign-in; the same token is taken from any older sign-in. */
    public function register(MobileAppToken $sign, string $token): void
    {
        $hash = hash('sha256', $token);

        MobileAppToken::query()->where('push_token_hash', $hash)->whereKeyNot($sign->getKey())
            ->update(['push_token' => null, 'push_token_hash' => null]);

        $sign->forceFill(['push_token' => $token, 'push_token_hash' => $hash])->save();
    }

    public function unregister(MobileAppToken $sign): void
    {
        $sign->forceFill(['push_token' => null, 'push_token_hash' => null])->save();
    }

    /** @param  array<string, scalar|null>  $data  e.g. ['route' => 'payouts'] */
    public function toUser(User $user, string $title, string $body, array $data = []): void
    {
        $this->send(MobileAppToken::query()->where('user_id', $user->getKey()), $title, $body, $data);
    }

    /** @param  array<string, scalar|null>  $data */
    public function toAccount(InvestorPortalAccount $account, string $title, string $body, array $data = []): void
    {
        $this->send(MobileAppToken::query()->where('investor_portal_account_id', $account->getKey()), $title, $body, $data);
    }

    /** @param  array<string, scalar|null>  $data */
    protected function send($query, string $title, string $body, array $data): void
    {
        try {
            $signs = $query->whereNotNull('push_token_hash')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get();

            if ($signs->isEmpty() || ! $this->firebase->isConfigured()) {
                return;
            }

            foreach ($signs as $sign) {
                $result = $this->firebase->send((string) $sign->push_token, $title, $body, ['kind' => 'ims-app', ...$data], self::CHANNEL);

                if ($result->isStale()) {
                    $this->unregister($sign);
                } elseif (! $result->wasSent()) {
                    Log::warning('IMS app push failed.', ['error_code' => $result->errorCode]);
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
