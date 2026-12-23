<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ResellerTeamCommission;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\CompanyContext;
use App\Services\ResellerTeamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** The nightly check of the leaders' ledger: finds what does not agree, books again only what may be, tells the super admins once. */
class ResellerTeamReconcileTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTeam();
    }

    public function test_a_true_ledger_has_no_differences_whatever_happened_to_the_orders(): void
    {
        $lamp = $this->product('Lamp', 199.99);
        $this->topUp($this->member, 5000);
        $this->deliver($this->order($this->member, $lamp, 3));
        $this->order($this->member, $lamp);
        $this->order($this->member, $lamp, 2, 1000, 'zero');
        $this->order($this->member, $lamp)->update(['status' => Order::STATUS_CANCELLED]);
        $this->deliver($this->order($this->member, $lamp))->update(['status' => Order::STATUS_RETURNED]);
        app(ResellerTeamService::class)->block($this->leader, 'Check');
        $this->order($this->member, $lamp);
        $this->order($this->leader->fresh(), $lamp);

        $this->assertStringContainsString('agrees with its order', $this->reconcile());
    }

    public function test_it_finds_and_books_again_a_running_order(): void
    {
        $lamp = $this->product('Lamp', 200);
        [$wrong, $missing, $cancelled] = [$this->order($this->member, $lamp), $this->order($this->member, $lamp, 2), $this->order($this->member, $lamp)];
        $this->raw($wrong, ['amount' => 35, 'company_amount' => 185]);
        ResellerTeamCommission::query()->where('order_id', $missing->getKey())->delete();
        // Changed past the application, as a hand-made database change would.
        Order::query()->whereKey($cancelled->getKey())->toBase()->update(['status' => Order::STATUS_CANCELLED]);

        $output = $this->reconcile();
        $this->assertStringContainsString('The leader\'s share is 35 in the ledger and 20 on the order.', $output);
        $this->assertStringContainsString('no row in the ledger', $output);
        $this->assertStringContainsString('The row is pending, the order is cancelled.', $output);
        $this->assertSame(35.0, (float) $wrong->teamCommission()->sole()->amount, 'Without --fix nothing changes.');

        $this->assertStringContainsString('3 order(s) booked again', $this->reconcile(['--fix' => true]));
        $this->assertSame([20.0, 200.0], [(float) $wrong->teamCommission()->sole()->amount, (float) $wrong->teamCommission()->sole()->company_amount]);
        $this->assertSame(40.0, (float) $missing->teamCommission()->sole()->amount);
        $this->assertSame('cancelled', $cancelled->teamCommission()->sole()->status);
        $this->assertStringContainsString('agrees with its order', $this->reconcile());
    }

    public function test_a_delivered_orders_share_is_reported_but_never_rewritten(): void
    {
        $order = $this->deliver($this->order($this->member, $this->product('Lamp', 200)));
        OrderItem::query()->where('order_id', $order->getKey())->toBase()->update(['quantity' => 3]);

        $output = $this->reconcile(['--fix' => true]);
        $this->assertStringContainsString('The leader\'s share is 20 in the ledger and 60 on the order.', $output);
        $this->assertStringContainsString('no, check by hand', $output);
        $this->assertSame(20.0, (float) $order->teamCommission()->sole()->amount);
    }

    public function test_it_checks_holds_and_whose_row_it_is(): void
    {
        $lamp = $this->product('Lamp', 200);
        [$held, $other, $free] = [$this->order($this->member, $lamp), $this->order($this->member, $lamp), $this->order($this->member, $lamp)];
        $this->raw($held, ['held_amount' => 20]);
        $this->raw($other, ['leader_id' => $this->makeReseller('Another Leader', '01711000041', ['team_leader_status' => Customer::LEADER_APPROVED])->getKey()]);
        $output = $this->reconcile();
        $this->assertStringContainsString('on hold, but the leader is not blocked', $output);
        $this->assertStringContainsString('for another leader', $output);
        $this->assertStringNotContainsString($free->order_number, $output);

        $this->reconcile(['--fix' => true]);
        $this->assertStringContainsString('agrees with its order', $this->reconcile());

        $this->leader->forceFill(['team_leader_status' => Customer::LEADER_BLOCKED])->save();
        $this->assertStringContainsString('blocked, but the share is not on hold', $this->reconcile());
    }

    public function test_super_admins_hear_about_a_difference_once(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $manager->companies()->syncWithoutDetaching([$this->company->getKey()]);
        $order = $this->order($this->member, $this->product('Lamp', 200));
        Notification::fake();

        $this->reconcile(['--alert' => true]);
        Notification::assertNothingSent();

        $this->raw($order, ['amount' => 35]);
        $this->reconcile();
        Notification::assertNothingSent();
        $this->reconcile(['--alert' => true]);
        $this->reconcile(['--alert' => true]);
        Notification::assertSentToTimes($admin, BusinessAlert::class, 1);
        Notification::assertNotSentTo($manager, BusinessAlert::class);

        // Another difference is news again.
        $this->raw($order, ['amount' => 36]);
        $this->reconcile(['--alert' => true]);
        Notification::assertSentToTimes($admin, BusinessAlert::class, 2);
    }

    protected function reconcile(array $options = []): string
    {
        app(CompanyContext::class)->clear();
        $this->assertSame(0, Artisan::call('reseller:team-reconcile', $options));
        $output = Artisan::output();
        $this->assertNull(app(CompanyContext::class)->id());
        app(CompanyContext::class)->set($this->company);

        return $output;
    }

    protected function raw(Order $order, array $values): void
    {
        ResellerTeamCommission::query()->where('order_id', $order->getKey())->toBase()->update($values);
    }
}
