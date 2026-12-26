<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\User;
use App\Support\ListHeaderActions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

/**
 * A list page shows one main button and keeps the rest under "⋯" (menu redesign, 2026-12-26).
 */
class ListHeaderActionsTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_stays_a_button_and_the_rest_goes_under_more(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $page = Livewire::test(ListCustomers::class)
            ->assertSee('zz-header-more', false)
            ->assertActionExists('importCsv')
            ->assertActionExists('exportCsv')
            ->instance();

        [$buttons, $more] = ListHeaderActions::split($page->getCachedHeaderActions());

        $this->assertCount(1, $buttons);
        $this->assertInstanceOf(CreateAction::class, $buttons[0]);
        $this->assertSame(['importCsv', 'downloadSampleCsv', 'exportCsv', 'trash'], array_map(fn (Action $action): string => $action->getName(), $more));
    }

    public function test_a_pinned_action_stays_a_button(): void
    {
        $actions = [Action::make('add')->extraAttributes(['data-header-pinned' => true]), Action::make('deduct')];

        [$buttons, $more] = ListHeaderActions::split($actions);

        $this->assertSame([$actions[0]], $buttons);
        $this->assertSame([$actions[1]], $more);
    }

    public function test_a_page_without_a_create_button_keeps_its_first_action(): void
    {
        $actions = [Action::make('trash'), Action::make('exportPdf'), Action::make('exportCsv')];

        [$buttons, $more] = ListHeaderActions::split($actions);

        $this->assertSame([$actions[1]], $buttons);
        $this->assertSame([$actions[0], $actions[2]], $more);
    }

    public function test_one_button_alone_needs_no_menu(): void
    {
        $create = [CreateAction::make()];
        $hiddenCreate = [Action::make('trash'), CreateAction::make()->visible(false)];

        $this->assertSame($create, ListHeaderActions::arrange($create));
        $this->assertSame($hiddenCreate, ListHeaderActions::arrange($hiddenCreate));
    }

    public function test_someone_who_may_not_create_gets_only_the_menu(): void
    {
        $arranged = ListHeaderActions::arrange([Action::make('trash'), Action::make('exportCsv'), CreateAction::make()->visible(false)]);

        $this->assertCount(1, $arranged);
        $this->assertInstanceOf(ActionGroup::class, $arranged[0]);
    }

    public function test_the_reports_page_follows_the_same_rule(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->assertTrue(ListHeaderActions::appliesTo(Livewire::test(Reports::class)->instance()));
    }
}
