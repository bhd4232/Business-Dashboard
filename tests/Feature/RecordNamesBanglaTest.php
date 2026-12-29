<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\RelationManagers\CostsRelationManager;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

use function Filament\Support\get_model_label;

/**
 * Filament builds "New :record", "Create :record" and "No :records found" from the name of the records. A name left as the
 * model's own gave half-English text on a Bangla screen ("নতুন product"), so every list and every tab names them in Bangla.
 */
class RecordNamesBanglaTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_list_and_tab_names_its_records_in_bangla(): void
    {
        app()->setLocale('bn');
        $english = [];

        foreach (Filament::getPanels() as $panel) {
            Filament::setCurrentPanel($panel);

            foreach ($panel->getResources() as $resource) {
                $names = [
                    "{$resource} one" => $resource::getModelLabel(),
                    "{$resource} many" => $resource::getPluralModelLabel(),
                ];

                foreach ($resource::getRelations() as $manager) {
                    $owner = new ($resource::getModel());
                    $model = $owner->{$manager::getRelationshipName()}()->getRelated()::class;
                    $pages = $resource::getPages();

                    $names["{$manager} title"] = $manager::getTitle($owner, ($pages['edit'] ?? $pages['view'] ?? $pages['index'])->getPage());
                    $names["{$manager} one"] = $this->managerName($manager, 'getModelLabel') ?? __(get_model_label($model));
                    $names["{$manager} many"] = $this->managerName($manager, 'getPluralModelLabel') ?? __(Str::plural(get_model_label($model)));
                }

                foreach ($names as $where => $name) {
                    // No Bangla letter at all, or an English plural "s" stuck to a Bangla word.
                    // A short name in capitals ("SMS", "KYC") is read as it is in Bangla too.
                    if (preg_match('/^[A-Z]{2,}$/', $name)) {
                        continue;
                    }

                    if (! preg_match('/\p{Bengali}/u', $name) || preg_match('/\p{Bengali}s\b/u', $name)) {
                        $english[$where] = $name;
                    }
                }
            }
        }

        $this->assertSame([], $english);
    }

    public function test_the_button_of_a_list_is_bangla_and_english_reads_as_before(): void
    {
        $this->signIn();

        app()->setLocale('en');
        $this->assertSame('product', ProductResource::getModelLabel());

        app()->setLocale('bn');
        $this->assertSame('প্রোডাক্ট', ProductResource::getModelLabel());
        Livewire::test(ListProducts::class)
            ->assertSee(__('filament-actions::create.single.label', ['label' => 'প্রোডাক্ট']));
    }

    public function test_a_tab_that_sets_no_name_takes_the_translated_model_name(): void
    {
        $this->signIn();
        $customer = Customer::query()->create(['name' => 'Buyer', 'phone' => '01755555555', 'opening_balance' => 0, 'is_active' => true]);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'status' => Order::STATUS_DRAFT]);
        app()->setLocale('bn');

        Livewire::test(CostsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->assertSee(__('filament-actions::create.single.label', ['label' => 'অর্ডারের খরচ']))
            ->assertSee(__('filament-tables::table.empty.heading', ['model' => 'অর্ডারের খরচ']));
    }

    private function managerName(string $manager, string $method): ?string
    {
        return (new ReflectionMethod($manager, $method))->invoke(null);
    }

    private function signIn(): void
    {
        $company = Company::query()->create([
            'name' => 'Names Co', 'slug' => 'names-co', 'invoice_prefix' => 'NMS',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }
}
