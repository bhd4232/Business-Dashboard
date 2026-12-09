<?php

namespace Tests\Feature\Api;

use App\Models\MobileAppToken;
use App\Models\User;
use App\Services\FirebaseHttpV1Sender;
use App\Services\MobileAppPushService;
use App\Support\FirebasePushResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAppPushTest extends TestCase
{
    use RefreshDatabase;

    private const FCM = 'fcm-token-aaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function test_the_phone_registers_and_removes_its_token(): void
    {
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        [$row, $plain] = MobileAppToken::issue($user, 'phone', '127.0.0.1');
        $h = ['Authorization' => 'Bearer '.$plain];

        $this->postJson('/api/v1/app/push/token', ['token' => self::FCM], $h)->assertOk();
        $this->assertSame(self::FCM, $row->fresh()->push_token);
        $this->assertSame(hash('sha256', self::FCM), $row->fresh()->push_token_hash);

        $this->deleteJson('/api/v1/app/push/token', [], $h)->assertOk();
        $this->assertNull($row->fresh()->push_token);
    }

    public function test_it_needs_a_sign_in_and_a_real_token(): void
    {
        $this->postJson('/api/v1/app/push/token', ['token' => self::FCM])->assertUnauthorized();

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        [, $plain] = MobileAppToken::issue($user, 'phone', '127.0.0.1');
        $this->postJson('/api/v1/app/push/token', ['token' => 'x'], ['Authorization' => 'Bearer '.$plain])->assertStatus(422);
    }

    public function test_a_token_moves_to_the_newest_sign_in(): void
    {
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        [$old] = MobileAppToken::issue($user, 'phone', '127.0.0.1');
        [$new] = MobileAppToken::issue($user, 'phone', '127.0.0.1');
        $push = app(MobileAppPushService::class);

        $push->register($old, self::FCM);
        $push->register($new, self::FCM);

        $this->assertNull($old->fresh()->push_token);
        $this->assertSame(self::FCM, $new->fresh()->push_token);
    }

    public function test_push_goes_to_every_live_sign_in_and_a_dead_token_is_dropped(): void
    {
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        [$a] = MobileAppToken::issue($user, 'phone', '127.0.0.1');
        [$b] = MobileAppToken::issue($user, 'tablet', '127.0.0.1');
        $push = app(MobileAppPushService::class);
        $push->register($a, self::FCM);
        $push->register($b, self::FCM.'-b');

        $sent = [];
        $fake = new class($sent) extends FirebaseHttpV1Sender
        {
            public function __construct(public array &$sent) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(string $token, string $title, string $body, array $data = [], string $channelId = 'app-updates'): FirebasePushResult
            {
                $this->sent[] = [$token, $title, $data['route'] ?? null, $channelId];

                return str_ends_with($token, '-b') ? FirebasePushResult::stale('UNREGISTERED', 'gone') : FirebasePushResult::sent();
            }
        };

        (new MobileAppPushService($fake))->toUser($user, 'Hello', 'Body', ['route' => 'investor']);

        $this->assertCount(2, $sent);
        $this->assertSame([self::FCM, 'Hello', 'investor', 'ims-news'], $sent[0]);
        $this->assertSame(self::FCM, $a->fresh()->push_token);
        $this->assertNull($b->fresh()->push_token);
    }
}
