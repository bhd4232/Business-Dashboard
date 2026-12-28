<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerProduct;
use App\Models\ResellerTeamCommission;
use App\Models\StockMovement;
use App\Services\ResellerBalanceStatementService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderAssignmentService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use App\Services\ResellerTeamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The money of the team program (21_RESELLER_TEAM_REFERRAL_PLAN.md): a member buys at the company's price + 10%, the
 * 10% is the leader's once the order is delivered, and the company gets the same as from any reseller.
 */
class ResellerTeamMoneyTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->buildTeam();
    }

    public function test_a_member_pays_the_team_price_and_the_leader_earns_the_difference_on_delivery(): void
    {
        $ring = $this->product('Ring', 200);
        $placement = app(ResellerOrderPlacementService::class);
        $this->assertSame(200.0, $placement->basePrice($this->leader, $ring));
        $this->assertSame(220.0, $placement->basePrice($this->member, $ring));

        $order = $this->order($this->member, $ring, 3, 300);
        $line = $order->items()->sole();
        $this->assertSame([220.0, 20.0], [(float) $line->reseller_base_price, (float) $line->reseller_team_share]);

        // The member's own profit is counted from the price they pay: (300 - 220) x 3.
        $this->assertSame(240.0, (float) ResellerCommission::query()->where('order_id', $order->getKey())->sole()->amount);
        $row = $this->row($order);
        $this->assertSame([$this->leader->getKey(), $this->member->getKey(), 600.0, 60.0, 'pending'], [$row->leader_id, $row->member_id, (float) $row->company_amount, (float) $row->amount, $row->status]);
        $this->assertSame([60.0, 0.0, 0.0], $this->figures());

        $this->deliver($order);
        $this->assertSame([0.0, 60.0, 60.0], $this->figures());
        $this->assertSame(240.0, app(ResellerCommissionService::class)->balances($this->member)['available']);

        // A delivered order that comes back earns nobody anything.
        $order->fresh()->update(['status' => Order::STATUS_RETURNED]);
        $this->assertSame([0.0, 0.0, 0.0], $this->figures());
        $this->assertSame('cancelled', $this->row($order)->status);
    }

    public function test_the_leaders_and_every_other_resellers_own_orders_have_no_share(): void
    {
        $other = $this->makeReseller('Direct Dina', '01711000003');
        $ring = $this->product('Ring', 200, resellers: [$this->leader, $other]);

        foreach ([$this->leader, $other] as $reseller) {
            $order = $this->order($reseller, $ring, 1, 300);
            $this->assertSame([200.0, null], [(float) $order->items()->sole()->reseller_base_price, $order->items()->sole()->reseller_team_share]);
        }

        $this->assertSame(0, ResellerTeamCommission::query()->count());
    }

    public function test_nothing_happens_while_the_program_is_off(): void
    {
        $this->settings(['reseller_team_enabled' => false]);
        $ring = $this->product('Ring', 200);

        $order = $this->order($this->member, $ring, 1, 300);

        $this->assertSame(200.0, (float) $order->items()->sole()->reseller_base_price);
        $this->assertSame(0, ResellerTeamCommission::query()->count());

        // Turned on later, the order that was already placed stays as it was.
        $this->settings(['reseller_team_enabled' => true]);
        $this->deliver($order);
        $this->assertSame(200.0, (float) $order->items()->sole()->reseller_base_price);
        $this->assertSame(0, ResellerTeamCommission::query()->count());
    }

    public function test_a_new_rate_changes_only_new_orders_and_a_delivered_share_is_final(): void
    {
        $ring = $this->product('Ring', 200);
        $old = $this->order($this->member, $ring, 1, 400);
        $this->settings(['reseller_team_rate' => 15]);
        $new = $this->order($this->member, $ring, 1, 400);

        $this->assertSame([20.0, 30.0], [(float) $this->row($old)->amount, (float) $this->row($new)->amount]);

        $this->deliver($old);
        $old->items()->sole()->update(['quantity' => 5]);
        $this->assertSame(20.0, (float) $this->row($old)->amount);
        app(ResellerCommissionService::class)->sync($old->fresh());
        $this->assertSame(1, ResellerTeamCommission::query()->where('order_id', $old->getKey())->count());
    }

    public function test_paid_in_advance_orders_give_the_leader_the_same_share(): void
    {
        $ring = $this->product('Ring', 200);

        foreach (['zero', 'own'] as $method) {
            $order = $this->order($this->member, $ring, 2, 350, $method);
            $line = $order->items()->sole();

            // The reseller pays 220 a piece in advance; there is no profit line, the leader still earns 20 a piece.
            $this->assertSame([220.0, null, 20.0], [(float) $line->unit_price, $line->reseller_base_price, (float) $line->reseller_team_share], $method);
            $this->assertSame([400.0, 40.0], [(float) $this->row($order)->company_amount, (float) $this->row($order)->amount], $method);
        }
    }

    public function test_paying_a_cash_on_delivery_order_from_the_balance_keeps_the_share(): void
    {
        $ring = $this->product('Ring', 200);
        $this->topUp($this->member, 5000);
        $order = $this->order($this->member, $ring, 2, 350);

        app(ResellerOwnCourierService::class)->payFromBalance($order);

        $this->assertSame(220.0, (float) $order->items()->sole()->unit_price);
        $this->assertSame([400.0, 40.0], [(float) $this->row($order)->company_amount, (float) $this->row($order)->amount]);
    }

    public function test_changing_the_order_and_its_delivery_method_keeps_the_share_right(): void
    {
        $ring = $this->product('Ring', 200);
        $chain = $this->product('Chain', 100);
        $order = $this->order($this->member, $ring, 1, 300);
        $buyer = ['name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10, Road 5'];
        $payment = ['payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => 'EDIT1'];
        $service = app(ResellerOrderPlacementService::class);
        $line = fn (): OrderItem => $order->items()->where('product_id', $ring->getKey())->sole();

        $order = $service->updateOrder($this->member, $order, $buyer, [
            ['item_id' => $line()->getKey(), 'quantity' => 2, 'price' => 300],
            ['product_id' => $chain->getKey(), 'quantity' => 3, 'price' => 200],
        ]);
        $this->assertSame([700.0, 70.0], [(float) $this->row($order)->company_amount, (float) $this->row($order)->amount]);

        // Store delivery -> zero condition -> store delivery.
        $chainLine = fn (): OrderItem => $order->items()->where('product_id', $chain->getKey())->sole();
        $lines = fn (): array => [['item_id' => $line()->getKey(), 'quantity' => 2, 'price' => 300], ['item_id' => $chainLine()->getKey(), 'quantity' => 3, 'price' => 200]];
        $order = $service->updateOrder($this->member, $order, $buyer, $lines(), payment: $payment, method: 'zero');
        $this->assertSame([220.0, 700.0, 70.0], [(float) $line()->unit_price, (float) $this->row($order)->company_amount, (float) $this->row($order)->amount]);
        $order = $service->updateOrder($this->member, $order, $buyer, $lines(), method: 'store');
        $this->assertSame([220.0, 700.0, 70.0], [(float) $line()->reseller_base_price, (float) $this->row($order)->company_amount, (float) $this->row($order)->amount]);
    }

    public function test_variations_and_the_cost_per_unit_are_part_of_the_companys_price(): void
    {
        $this->settings(['reseller_cost_per_unit' => 5]);
        $shirt = $this->product('Shirt', null, 500, ['has_variants' => true]);
        $variant = ProductVariant::query()->create([
            'company_id' => $this->company->getKey(), 'product_id' => $shirt->getKey(), 'sku' => 'SH-R', 'options' => ['Colour' => 'Red'],
            'sale_price' => 95, 'reseller_suggested_price' => 300, 'cost_price' => 40, 'stock' => 0, 'is_active' => true,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $shirt->getKey(), 'product_variant_id' => $variant->getKey(), 'type' => 'opening', 'quantity' => 50]);

        $order = app(ResellerOrderPlacementService::class)->place($this->member, ['name' => 'B', 'phone' => '01877886239', 'address' => 'Dhaka, Mirpur 10', 'note' => null], [
            ['product_id' => $shirt->getKey(), 'variant_id' => $variant->getKey(), 'quantity' => 2, 'price' => 300],
        ]);

        // (95 + 5) + 10% = 110 a piece.
        $this->assertSame(110.0, (float) $order->items()->sole()->reseller_base_price);
        $this->assertSame([200.0, 20.0], [(float) $this->row($order)->company_amount, (float) $this->row($order)->amount]);
    }

    public function test_a_product_with_no_wholesale_rate_gives_no_share(): void
    {
        $plain = $this->product('Plain', null, 80);

        $order = $this->order($this->member, $plain, 1, 90);

        $this->assertSame([80.0, null], [(float) $order->items()->sole()->reseller_base_price, $order->items()->sole()->reseller_team_share]);
        $this->assertSame(0, ResellerTeamCommission::query()->count());
    }

    public function test_staff_changes_in_the_erp_follow_the_same_rule(): void
    {
        $ring = $this->product('Ring', 200);
        $chain = $this->product('Chain', 100);
        $order = $this->order($this->member, $ring, 1, 300);

        // A product added to the order by staff.
        $added = OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $chain->getKey(), 'quantity' => 1, 'unit_price' => 150]);
        $this->assertSame([110.0, 10.0], [(float) $added->fresh()->reseller_base_price, (float) $added->fresh()->reseller_team_share]);
        $this->assertSame(30.0, (float) $this->row($order)->amount);

        // On a prepaid order the added line's own price is what the member pays: the leader never gets more than what is above the company's price.
        $zero = $this->order($this->member, $ring, 1, 300, 'zero');
        $full = OrderItem::query()->create(['order_id' => $zero->getKey(), 'product_id' => $chain->getKey(), 'quantity' => 1, 'unit_price' => 150]);
        $cheap = OrderItem::query()->create(['order_id' => $zero->getKey(), 'product_id' => $chain->getKey(), 'quantity' => 1, 'unit_price' => 104]);
        $below = OrderItem::query()->create(['order_id' => $zero->getKey(), 'product_id' => $chain->getKey(), 'quantity' => 1, 'unit_price' => 90]);
        $this->assertSame([10.0, 4.0, 0.0], [(float) $full->fresh()->reseller_team_share, (float) $cheap->fresh()->reseller_team_share, (float) $below->fresh()->reseller_team_share]);

        // An ERP order given to the member, then to a reseller with no leader.
        $direct = $this->makeReseller('Direct Dina', '01711000003');
        $erp = Order::query()->create(['customer_id' => $this->makeReseller('Walk in', '01799000001', ['reseller_status' => 'none'])->getKey(), 'order_date' => now(), 'status' => 'draft', 'reseller_customer_id' => $this->member->getKey()]);
        OrderItem::query()->create(['order_id' => $erp->getKey(), 'product_id' => $ring->getKey(), 'quantity' => 1, 'unit_price' => 300]);
        $assignment = app(ResellerOrderAssignmentService::class);
        $assignment->stampBasePrices($erp->fresh());
        $this->assertSame(20.0, (float) $this->row($erp)->amount);
        $this->assertSame(80.0, $assignment->maxDiscount(null, $this->member->getKey(), ['a' => ['product_id' => $ring->getKey(), 'quantity' => 1, 'unit_price' => 300]]));

        $erp->fresh()->update(['reseller_customer_id' => $direct->getKey()]);
        $assignment->applyEdit($erp->fresh(), $this->member->getKey());
        $this->assertNull(ResellerTeamCommission::query()->where('order_id', $erp->getKey())->first());
        $this->assertSame([200.0, null], [(float) $erp->items()->sole()->reseller_base_price, $erp->items()->sole()->reseller_team_share]);
    }

    public function test_the_share_is_withdrawn_with_the_leaders_own_profit_and_the_statement_agrees(): void
    {
        $ring = $this->product('Ring', 200);
        $this->deliver($this->order($this->leader, $ring, 1, 300));
        $this->deliver($this->order($this->member, $ring, 5, 300));
        $service = app(ResellerCommissionService::class);

        $this->assertSame([100.0, 100.0, 200.0], [$service->balances($this->leader)['earned'], $service->balances($this->leader)['team_earned'], $service->balances($this->leader)['available']]);
        $this->assertNull($service->requestPayout($this->leader, 200.01, ResellerPayoutRequest::METHODS[array_key_first(ResellerPayoutRequest::METHODS)], 'x'));
        $this->assertNotNull($service->requestPayout($this->leader, 150, (string) array_key_first(ResellerPayoutRequest::METHODS), 'x'));
        $this->assertSame(50.0, $service->balances($this->leader)['available']);

        $statement = app(ResellerBalanceStatementService::class)->build($this->leader);
        $this->assertSame(50.0, $statement['balance']);
        $this->assertContains('Team share of a delivered member order', $statement['rows']->pluck('description')->all());
        $this->assertNotContains('Team share of a delivered member order', app(ResellerBalanceStatementService::class)->build($this->member)['rows']->pluck('description')->all());
    }

    public function test_blocking_a_leader_holds_their_share_but_never_their_own_profit(): void
    {
        $ring = $this->product('Ring', 200);
        $this->deliver($this->order($this->leader, $ring, 1, 300)); // own profit 100
        $first = $this->deliver($this->order($this->member, $ring, 5, 300)); // share 100
        $running = $this->order($this->member, $ring, 1, 300); // share 20, waiting
        $service = app(ResellerTeamService::class);

        $service->block($this->leader, 'Broke the rules');
        $this->assertTrue($this->leader->isBlockedLeader());
        $this->assertSame(['pending' => 0.0, 'earned' => 0.0, 'held' => 120.0], $service->balances($this->leader));
        $this->assertSame(100.0, app(ResellerCommissionService::class)->balances($this->leader)['available']);

        // The member's price stays, and a new order's share is held from the start.
        $new = $this->deliver($this->order($this->member, $ring, 1, 300));
        $this->assertSame(220.0, (float) $new->items()->sole()->reseller_base_price);
        $this->deliver($running);
        $this->assertSame(140.0, $service->balances($this->leader)['held']);

        // The appeal is accepted: everything on hold is theirs, as its order stands.
        $service->unblock($this->leader, 'Cleared');
        $this->assertSame(['pending' => 0.0, 'earned' => 140.0, 'held' => 0.0], $service->balances($this->leader));
        $this->assertSame(240.0, app(ResellerCommissionService::class)->balances($this->leader)['available']);
        $this->assertSame(100.0, (float) $this->row($first)->amount);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reseller_team_leader_blocked', 'auditable_id' => $this->leader->getKey()]);
    }

    public function test_a_block_holds_no_more_than_what_is_left_after_withdrawals(): void
    {
        $ring = $this->product('Ring', 200);
        $this->deliver($this->order($this->leader, $ring, 1, 300)); // own 100
        $this->deliver($this->order($this->member, $ring, 5, 300)); // share 100
        $service = app(ResellerCommissionService::class);
        $service->requestPayout($this->leader, 130, (string) array_key_first(ResellerPayoutRequest::METHODS), 'x');

        app(ResellerTeamService::class)->block($this->leader, 'Broke the rules');

        // 70 was left, so 70 is held and the balance is 0, not below; a new profit of their own can be withdrawn.
        $this->assertSame([70.0, 0.0], [$service->balances($this->leader)['team_held'], $service->balances($this->leader)['available']]);
        $this->deliver($this->order($this->leader, $ring, 1, 300));
        $this->assertSame(100.0, $service->balances($this->leader)['available']);
    }

    public function test_staff_decide_what_happens_to_held_money_row_by_row(): void
    {
        $ring = $this->product('Ring', 200);
        $kept = $this->deliver($this->order($this->member, $ring, 1, 300));
        $lost = $this->deliver($this->order($this->member, $ring, 2, 300));
        $running = $this->order($this->member, $ring, 3, 300);
        $service = app(ResellerTeamService::class);
        $service->block($this->leader, 'Broke the rules');

        $this->assertSame(1, $service->decideHeld($this->leader, [$this->row($kept)->getKey()], true, 'Earned before'));
        $this->assertSame(2, $service->decideHeld($this->leader, [$this->row($lost)->getKey(), $this->row($running)->getKey()], false, 'Fake orders'));
        // Decided once: asking again changes nothing.
        $this->assertSame(0, $service->decideHeld($this->leader, [$this->row($lost)->getKey()], true, 'Again'));

        $this->assertSame(['pending' => 0.0, 'earned' => 20.0, 'held' => 0.0], $service->balances($this->leader));
        $this->deliver($running);
        $this->assertSame(['pending' => 0.0, 'earned' => 20.0, 'held' => 0.0], $service->balances($this->leader));
        $this->assertSame(['payable', 'forfeited', 'forfeited'], [$this->row($kept)->state(), $this->row($lost)->state(), $this->row($running)->state()]);

        // Accepting the appeal later does not bring back what was decided.
        $service->unblock($this->leader, 'Cleared');
        $this->assertSame(20.0, $service->balances($this->leader)['earned']);
    }

    public function test_a_member_who_leads_a_team_buys_at_the_rate_the_company_set_and_only_their_own_leader_earns_on_it(): void
    {
        $ring = $this->product('Ring', 200);
        $this->member->forceFill(['team_leader_status' => Customer::LEADER_APPROVED, 'referral_code' => 'mitu-shop'])->save();
        $below = $this->makeReseller('Second Sumi', '01711000004', ['referred_by_customer_id' => $this->member->getKey()]);
        ResellerProduct::query()->create(['customer_id' => $below->getKey(), 'product_id' => $ring->getKey(), 'is_active' => true]);

        // Their own team's share is theirs; the leader above gets nothing from that team.
        $team = $this->order($below, $ring, 1, 300);
        $this->assertSame([$this->member->getKey(), 20.0], [$this->row($team)->leader_id, (float) $this->row($team)->amount]);

        foreach ([[10, 220.0, 20.0], [5, 210.0, 10.0]] as [$premium, $price, $share]) {
            $this->settings(['reseller_team_leader_own_premium' => $premium]);
            $own = $this->order($this->member, $ring, 1, 300);
            $this->assertSame([$price, $this->leader->getKey(), $share], [(float) $own->items()->sole()->reseller_base_price, $this->row($own)->leader_id, (float) $this->row($own)->amount]);
        }

        $this->settings(['reseller_team_leader_own_premium' => 0]);
        $own = $this->order($this->member, $ring, 1, 300);
        $this->assertSame(200.0, (float) $own->items()->sole()->reseller_base_price);
        $this->assertNull(ResellerTeamCommission::query()->where('order_id', $own->getKey())->first());
    }

    public function test_who_brought_a_reseller_in_can_never_be_changed(): void
    {
        $other = $this->makeReseller('Direct Dina', '01711000003');

        foreach ([
            fn () => $this->member->forceFill(['referred_by_customer_id' => $other->getKey()])->save(),
            fn () => $this->member->fresh()->forceFill(['referred_by_customer_id' => null])->save(),
            fn () => $other->forceFill(['referred_by_customer_id' => $this->leader->getKey()])->save(),
        ] as $change) {
            try {
                $change();
                $this->fail('The leader was changed.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($this->leader->getKey(), $this->member->fresh()->referred_by_customer_id);
        $this->assertNull($other->fresh()->referred_by_customer_id);
    }

    protected function row(Order $order): ResellerTeamCommission
    {
        return ResellerTeamCommission::query()->where('order_id', $order->getKey())->sole();
    }

    /** @return list<float> the leader's waiting share, delivered share and withdrawable balance */
    protected function figures(): array
    {
        $balances = app(ResellerCommissionService::class)->balances($this->leader);

        return [$balances['team_pending'], $balances['team_earned'], $balances['available']];
    }
}
