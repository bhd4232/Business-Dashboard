<?php

namespace Tests\Feature;

use App\Filament\Resources\StaffSheets\Pages\CreateStaffSheet;
use App\Filament\Resources\StaffSheets\Pages\EditStaffSheet;
use App\Filament\Resources\StaffSheets\Pages\ListStaffSheets;
use App\Filament\Resources\StaffSheets\Pages\TrashedStaffSheets;
use App\Filament\Resources\StaffSheets\StaffSheetResource;
use App\Models\Company;
use App\Models\StaffSheet;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\StaffSheetConflictException;
use App\Services\StaffSheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Staff sheets (Noor Solar move, step 1b part 2; the website's `src/lib/mobile/sheets.ts`): templates, the 2 MB limit,
 * team / private, who may delete, and the save conflict check (409).
 */
class StaffSheetsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    public function test_the_templates_match_the_website(): void
    {
        $service = app(StaffSheetService::class);

        $blank = $service->create('Notes', 'blank', 'team', $this->admin);
        $this->assertSame([20, 6], [$blank->row_count, $blank->col_count]);
        $this->assertSame($this->admin->getKey(), $blank->owner_id);
        $this->assertSame((int) $this->company->getKey(), (int) $blank->company_id);

        $prices = $service->create('  Battery   prices ', 'price-list', 'private', $this->admin);
        $this->assertSame('Battery prices', $prices->title);
        $this->assertSame([9, 7], [$prices->row_count, $prices->col_count]);
        $this->assertSame('Model / Spec', $prices->data['columns'][0]['title']);
        $this->assertSame('=IF(E2>0,ROUND((F2-E2)/E2*100,1),"")', $prices->data['data'][1][6]);
        $this->assertSame([7, 1], $prices->data['mergeCells']['A1']);
        $this->assertSame(StaffSheet::VISIBILITY_PRIVATE, $prices->visibility);
    }

    public function test_a_save_after_someone_elses_is_refused_with_409(): void
    {
        $service = app(StaffSheetService::class);
        $other = $this->staff('manager');
        $sheet = $service->create('Price list', 'blank', 'team', $this->admin);
        $opened = $service->version($sheet);

        $service->save($sheet, ['data' => ['data' => [['a', 'b']]]], $opened, $other);
        $this->assertSame([1, 2, $other->getKey()], [$sheet->row_count, $sheet->col_count, $sheet->updated_by]);

        try {
            $service->save(StaffSheet::query()->find($sheet->getKey()), ['title' => 'Mine'], $opened, $this->admin);
            $this->fail('A stale save went through.');
        } catch (StaffSheetConflictException $exception) {
            $this->assertSame(409, $exception->render()->getStatusCode());
            $this->assertStringContainsString($other->name, $exception->getMessage());
        }

        $this->assertSame('Price list', $sheet->fresh()->title);

        // With the current version the save goes through.
        $service->save($sheet->fresh(), ['title' => 'Mine'], $service->version($sheet->fresh()), $this->admin);
        $this->assertSame('Mine', $sheet->fresh()->title);
    }

    public function test_the_grid_must_be_valid_and_at_most_two_megabytes(): void
    {
        $service = app(StaffSheetService::class);
        $sheet = $service->create('Big', 'blank', 'team', $this->admin);

        foreach (['not json', ['columns' => []], ['data' => ['x']], ['data' => [[str_repeat('x', StaffSheetService::MAX_BYTES)]]]] as $bad) {
            try {
                $service->save($sheet->fresh(), ['data' => $bad], null, $this->admin);
                $this->fail('A wrong grid was saved.');
            } catch (ValidationException) {
                // expected
            }
        }

        $this->assertSame(20, $sheet->fresh()->row_count);
    }

    public function test_private_sheets_are_only_for_their_owner_and_only_the_owner_changes_who_sees_it(): void
    {
        $service = app(StaffSheetService::class);
        $colleague = $this->staff('manager');
        $private = $service->create('My notes', 'blank', 'private', $this->admin);
        $team = $service->create('Team list', 'blank', 'team', $this->admin);

        $this->actingAs($colleague);
        $this->assertSame([$team->getKey()], StaffSheetResource::getEloquentQuery()->pluck('id')->all());
        $this->assertFalse(Gate::forUser($colleague)->allows('update', $private));
        $this->assertTrue(Gate::forUser($colleague)->allows('update', $team));

        $this->expectException(ValidationException::class);
        $service->save($team, ['visibility' => 'private'], null, $colleague);
    }

    public function test_who_may_delete_a_sheet(): void
    {
        $service = app(StaffSheetService::class);
        $owner = $this->staff('manager');
        $colleague = $this->staff('manager');
        $teamSheet = $service->create('Team list', 'blank', 'team', $owner);

        $this->assertTrue(Gate::forUser($owner)->allows('delete', $teamSheet));
        $this->assertFalse(Gate::forUser($colleague)->allows('delete', $teamSheet));
        // Someone who manages users clears up a team sheet left behind.
        $this->assertTrue(Gate::forUser($this->admin)->allows('delete', $teamSheet));

        UserRole::query()->create(['name' => 'No sheets', 'slug' => 'no_sheets', 'permissions' => ['dashboard.view', 'crm.view'], 'is_active' => true]);
        $outsider = $this->staff('no_sheets');
        $this->actingAs($outsider)->get(StaffSheetResource::getUrl('index'))->assertForbidden();
    }

    public function test_the_screens_create_edit_and_stop_a_stale_save(): void
    {
        $this->actingAs($this->admin);
        $this->get(StaffSheetResource::getUrl('index'))->assertOk();

        Livewire::test(CreateStaffSheet::class)
            ->fillForm(['title' => 'Inverter prices', 'visibility' => 'team', 'template' => 'price-list'])
            ->call('create')
            ->assertHasNoFormErrors();

        $sheet = StaffSheet::query()->sole();
        $this->assertSame(7, $sheet->col_count);

        $page = Livewire::test(EditStaffSheet::class, ['record' => $sheet->getKey()])
            ->assertFormSet(['title' => 'Inverter prices']);

        // Someone else saves meanwhile.
        app(StaffSheetService::class)->save($sheet->fresh(), ['title' => 'Changed by a colleague'], null, $this->staff('manager'));

        $page->fillForm(['title' => 'My title'])->call('save');
        $this->assertSame('Changed by a colleague', $sheet->fresh()->title);

        // Opened again, the save goes through and keeps the website's extra grid keys.
        Livewire::test(EditStaffSheet::class, ['record' => $sheet->getKey()])
            ->fillForm(['title' => 'My title'])
            ->call('save')
            ->assertHasNoFormErrors();
        $fresh = $sheet->fresh();
        $this->assertSame('My title', $fresh->title);
        $this->assertSame([7, 1], $fresh->data['mergeCells']['A1']);
        $this->assertSame(9, $fresh->row_count);

        Livewire::test(ListStaffSheets::class)->assertCanSeeTableRecords([$fresh]);
    }

    public function test_the_editor_heads_the_rows_with_the_column_names(): void
    {
        $sheet = app(StaffSheetService::class)->create('Battery prices', 'price-list', 'team', $this->admin);

        $this->assertSame('Model / Spec', StaffSheetResource::columnTitles($sheet)[0]);
        $blank = app(StaffSheetService::class)->create('Notes', 'blank', 'team', $this->admin);
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F'], StaffSheetResource::columnTitles($blank));

        $this->actingAs($this->admin);
        Livewire::test(EditStaffSheet::class, ['record' => $sheet->getKey()])
            ->assertSee('Model / Spec')
            ->assertActionExists('saveChanges')
            ->assertActionExists('addColumn')
            ->assertActionExists('delete');
    }

    public function test_the_list_and_its_trash_show_each_sheet_as_a_phone_card(): void
    {
        $sheet = app(StaffSheetService::class)->create('Courier charges', 'blank', 'private', $this->admin);
        $this->actingAs($this->admin);
        $this->app->setLocale('bn');

        Livewire::test(ListStaffSheets::class)
            ->assertSee(__(':rows rows × :cols columns', ['rows' => '২০', 'cols' => '৬']))
            ->assertSee(__('Open action'));
        $this->assertContains('zz-card-list-page', (new ListStaffSheets)->getPageClasses());

        $sheet->delete();
        $this->assertContains('zz-card-list-page', (new TrashedStaffSheets)->getPageClasses());
        Livewire::test(TrashedStaffSheets::class)->assertSee(__('Moved to trash at'))->assertSee('Courier charges');

        $this->app->setLocale('en');
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
