<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Support\ProductReportAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManagerConfiguration;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;

class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProductReportAction::make(),
            EditAction::make(),
        ];
    }

    /**
     * The two supporting tables are stacked folds below the product cards,
     * not hidden behind relation-manager tabs.
     */
    public function getRelationManagersContentComponent(): Component
    {
        $managers = $this->getCachedRelationManagers();
        $ownerRecord = $this->getRecord();
        $managerLivewireData = ['ownerRecord' => $ownerRecord, 'pageClass' => static::class];

        if ($activeLocale = (property_exists($this, 'activeLocale') ? $this->activeLocale : null)) {
            $managerLivewireData['activeLocale'] = $activeLocale;
        }

        return Group::make(
            collect($managers)
                ->map(function ($manager) use ($managerLivewireData): Livewire {
                    $normalizedManagerClass = $this->normalizeRelationManagerClass($manager);
                    $managerProperties = $manager instanceof RelationManagerConfiguration
                        ? [...$manager->relationManager::getDefaultProperties(), ...$manager->getProperties()]
                        : $manager::getDefaultProperties();

                    unset($managerProperties['lazy']);

                    return Livewire::make(
                        $normalizedManagerClass,
                        [
                            ...$managerLivewireData,
                            ...$managerProperties,
                        ],
                    )
                        ->key($normalizedManagerClass)
                        ->lazy(false);
                })
                ->values()
                ->all(),
        )->extraAttributes(['class' => 'zz-pv zz-pd-relations']);
    }
}
