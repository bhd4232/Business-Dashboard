<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin bell must never mix companies. This covers the database layer:
 * User::notifications() is backed by App\Models\DatabaseNotification, whose
 * global scope filters on the indexed company_id (plus null = system-wide).
 */
class NotificationCompanyScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_are_filtered_to_the_active_company(): void
    {
        $companyA = $this->company('Scope Co A');
        $companyB = $this->company('Scope Co B');
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->notify($user, 'A order', (string) $companyA->getKey());
        $this->notify($user, 'B order', (string) $companyB->getKey());
        $this->notify($user, 'System notice', null);

        $context = app(CompanyContext::class);

        $context->set($companyA);
        $this->assertSame(['A order', 'System notice'], $this->titles($user));

        $context->set($companyB);
        $this->assertSame(['B order', 'System notice'], $this->titles($user));

        $context->all();
        $this->assertSame(['A order', 'B order', 'System notice'], $this->titles($user));

        $context->none();
        $this->assertSame(['System notice'], $this->titles($user));

        $context->clear();
        $this->assertCount(3, $user->notifications()->get());
    }

    public function test_the_unread_badge_uses_the_same_company_scope(): void
    {
        $companyA = $this->company('Badge Co A');
        $companyB = $this->company('Badge Co B');
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->notify($user, 'A order', (string) $companyA->getKey());
        $this->notify($user, 'B order', (string) $companyB->getKey());

        $context = app(CompanyContext::class);
        $context->set($companyA);

        $this->assertSame(1, $user->unreadNotifications()->count());

        $context->set($companyB);

        $this->assertSame(1, $user->unreadNotifications()->count());
    }

    protected function notify(User $user, string $title, ?string $companyId): void
    {
        $user->notify(new BusinessAlert(
            'order.created',
            $title,
            'Body',
            $companyId === null ? [] : ['company_id' => $companyId],
            '/admin/sales/orders/1',
            'View order',
        ));
    }

    /**
     * @return list<string>
     */
    protected function titles(User $user): array
    {
        return $user->notifications()
            ->get()
            ->map(fn ($notification): string => (string) $notification->data['title'])
            ->sort()
            ->values()
            ->all();
    }

    protected function company(string $name): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(6),
            'invoice_prefix' => strtoupper(Str::random(4)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
    }
}
