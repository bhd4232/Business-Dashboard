<?php

namespace Tests\Feature;

use App\Filament\Resources\CompanyFaqs\CompanyFaqResource;
use App\Filament\Resources\Containers\ContainerResource;
use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Resources\QuickReplies\QuickReplyResource;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Lead;
use App\Models\User;
use App\Models\UserRole;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use ReflectionMethod;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Audit SEC-04: a model the Gate has no rule for is open to every signed-in
 * staff member, because Filament treats "no answer" as allowed.
 */
class ResourceAccessGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_without_the_permission_cannot_open_the_resources_that_used_to_be_open(): void
    {
        // Inventory staff: no CRM, no settings, no investments; purchasing view only.
        $this->actingAs(User::factory()->create(['role' => 'inventory_staff', 'is_active' => true]));

        foreach ([LeadResource::class, QuotationResource::class, CompanyFaqResource::class, QuickReplyResource::class, MediaResource::class, ExchangeRateResource::class] as $resource) {
            $this->assertFalse($resource::canViewAny(), $resource.' is open.');
        }

        foreach ([ShipmentResource::class, ContainerResource::class] as $resource) {
            $this->assertTrue($resource::canViewAny(), $resource.' follows purchasing.view.');
            $this->assertFalse($resource::canCreate(), $resource.' needs purchasing.create.');
        }
    }

    public function test_crm_view_opens_leads_and_crm_manage_changes_them(): void
    {
        UserRole::query()->create(['name' => 'CRM Reader', 'slug' => 'crm_reader', 'permissions' => ['dashboard.view', 'crm.view'], 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'crm_reader', 'is_active' => true]));

        $this->assertTrue(LeadResource::canViewAny());
        $this->assertTrue(QuotationResource::canViewAny());
        $this->assertFalse(LeadResource::canCreate());
        $this->assertFalse(Gate::allows('update', new Lead));
        $this->assertFalse(QuickReplyResource::canViewAny());

        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));

        $this->assertTrue(LeadResource::canCreate());
        $this->assertTrue(Gate::allows('update', new Lead));
        $this->assertTrue(QuickReplyResource::canViewAny());
        $this->assertTrue(CompanyFaqResource::canCreate());
        $this->assertFalse(MediaResource::canViewAny());
    }

    public function test_every_resource_has_an_access_rule(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));
        $open = [];

        foreach (Finder::create()->files()->in(app_path('Filament'))->name('*Resource.php') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], 'Filament/'.$file->getRelativePathname());

            if (! class_exists($class) || ! is_subclass_of($class, Resource::class)) {
                continue;
            }

            foreach (['canAccess', 'canViewAny'] as $method) {
                if ((new ReflectionMethod($class, $method))->getDeclaringClass()->getName() !== Resource::class
                    && ! str_starts_with((new ReflectionMethod($class, $method))->getDeclaringClass()->getName(), 'Filament\\')) {
                    continue 2;
                }
            }

            // No rule of its own: the Gate must give a yes or a no for its model.
            if (! $this->gateAnswers($class::getModel())) {
                $open[] = $class;
            }
        }

        $this->assertSame([], $open, 'These resources have no access rule: add the model to User::MODEL_MODULES, a rule in Gate::before, or canViewAny()/canAccess() on the resource.');
    }

    /** True when Gate::before returns a real answer (not null) for viewAny on the model. */
    protected function gateAnswers(string $model): bool
    {
        // A user with no permission at all: an unanswered Gate still lets Filament through,
        // so "denied for this user" is the proof that a rule exists.
        UserRole::query()->firstOrCreate(['slug' => 'no_rights'], ['name' => 'No rights', 'permissions' => ['dashboard.view'], 'is_active' => true]);
        $nobody = User::factory()->make(['role' => 'no_rights', 'is_active' => true]);
        $nobody->id = 999999;

        return Gate::forUser($nobody)->raw('viewAny', $model) === false;
    }
}
