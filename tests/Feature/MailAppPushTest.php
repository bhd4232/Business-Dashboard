<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\BusinessNotificationService;
use App\Services\FirebaseHttpV1Sender;
use App\Support\FirebasePushResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * ZamZam Mail push (docs/mail-android-app-plan.md, step 3): the phone is registered with the app it belongs to, the
 * mail app is sent new-mail alerts only, and a person who has both apps gets new-mail alerts in the mail app alone.
 */
class MailAppPushTest extends TestCase
{
    use RefreshDatabase;

    private const MAIL_APP = 'Mozilla/5.0 (Linux; Android 14; Pixel 8; wv) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36 ZamZamMail/1.0';

    private const ERP_APP = 'Mozilla/5.0 (Linux; Android 14; Pixel 8; wv) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36';

    public function test_a_phone_is_registered_with_the_app_it_came_from(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withHeader('User-Agent', self::MAIL_APP)
            ->postJson(route('admin.push-devices.store'), ['token' => 'mail-token', 'device_id' => 'mail-install', 'platform' => 'android'])
            ->assertCreated();
        $this->actingAs($user)->withHeader('User-Agent', self::ERP_APP)
            ->postJson(route('admin.push-devices.store'), ['token' => 'erp-token', 'device_id' => 'erp-install', 'platform' => 'android'])
            ->assertCreated();

        $this->assertSame(PushDevice::APP_MAIL, PushDevice::query()->where('device_id', 'mail-install')->value('app'));
        $this->assertSame(PushDevice::APP_ERP, PushDevice::query()->where('device_id', 'erp-install')->value('app'));
    }

    public function test_a_page_cannot_choose_its_app_by_sending_a_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withHeader('User-Agent', self::ERP_APP)
            ->postJson(route('admin.push-devices.store'), ['token' => 'erp-token', 'device_id' => 'erp-install', 'platform' => 'android', 'app' => 'mail'])
            ->assertCreated();

        $this->assertSame(PushDevice::APP_ERP, PushDevice::query()->sole()->app);
    }

    public function test_the_mail_app_is_sent_new_mail_only_and_the_erp_app_everything_else(): void
    {
        $user = $this->staff();
        $this->device($user, 'mail-token', PushDevice::APP_MAIL);
        $this->device($user, 'erp-token', PushDevice::APP_ERP);

        $sent = [];
        $this->mock(FirebaseHttpV1Sender::class, function (MockInterface $mock) use (&$sent): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('send')->andReturnUsing(function (string $token, string $title, string $body, array $data) use (&$sent): FirebasePushResult {
                $sent[] = [$token, $data['alert_kind']];

                return FirebasePushResult::sent('m');
            });
        });
        $service = app(BusinessNotificationService::class);

        $service->notifyUser($user, 'email.received', 'New email', 'Hello', ['thread_id' => '5'], '/admin/crm/email?thread=5');
        $this->assertSame([['mail-token', 'email.received']], $sent, 'New mail goes to the mail app alone.');

        $sent = [];
        $service->notifyUser($user, 'order.created', 'New order', 'INV-1');
        $this->assertSame([['erp-token', 'order.created']], $sent, 'Other alerts never reach the mail app.');
    }

    public function test_without_the_mail_app_new_mail_still_reaches_the_erp_app(): void
    {
        $user = $this->staff();
        $this->device($user, 'erp-token', PushDevice::APP_ERP);

        $this->mock(FirebaseHttpV1Sender::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('send')->once()->withArgs(fn (string $token, string $title, string $body, array $data): bool => $token === 'erp-token' && $data['alert_kind'] === 'email.received')
                ->andReturn(FirebasePushResult::sent('m'));
        });

        app(BusinessNotificationService::class)->notifyUser($user, 'email.received', 'New email', 'Hello', ['thread_id' => '5']);
    }

    public function test_an_inactive_mail_device_does_not_hide_new_mail_from_the_erp_app(): void
    {
        $user = $this->staff();
        $this->device($user, 'mail-token', PushDevice::APP_MAIL, active: false);
        $this->device($user, 'erp-token', PushDevice::APP_ERP);

        $this->mock(FirebaseHttpV1Sender::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('send')->once()->withArgs(fn (string $token): bool => $token === 'erp-token')
                ->andReturn(FirebasePushResult::sent('m'));
        });

        app(BusinessNotificationService::class)->notifyUser($user, 'email.received', 'New email', 'Hello', ['thread_id' => '5']);
    }

    private function staff(): User
    {
        $company = Company::query()->create([
            'name' => 'Push Co',
            'slug' => 'push-co',
            'invoice_prefix' => 'PUSH',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'manager', 'is_default' => true]]);

        return $user;
    }

    private function device(User $user, string $token, string $app, bool $active = true): PushDevice
    {
        return PushDevice::query()->create([
            'user_id' => $user->getKey(),
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'device_id' => 'installation-'.$token,
            'platform' => 'android',
            'app' => $app,
            'is_active' => $active,
            'last_seen_at' => now(),
        ]);
    }
}
