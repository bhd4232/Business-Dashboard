<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Order;
use App\Services\CompanyContext;
use App\Services\DuplicateOrderService;
use App\Services\NuportHistoryStockService;
use App\Services\NuportOrderImportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ListOrders extends ListRecords
{
    use HasListPageDesign;

    public const TAB_DUPLICATES = 'duplicates';

    protected static string $resource = OrderResource::class;

    /** The four cards come first, then the status tabs and the table. */
    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.orders.list-kpis'),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->importNuportOrdersAction(),
            $this->deductNuportStockAction(),
            OrdersTable::trashAction(),

            // The marker class keeps "New order" on the same row as the page
            // title on mobile (see .zz-orders-mobile-header-action in
            // resources/css/filament/admin/theme.css); Filament otherwise
            // stacks the header below its own sm breakpoint.
            CreateAction::make()
                ->icon('heroicon-m-plus')
                ->extraAttributes(['class' => 'zz-orders-mobile-header-action']),
        ];
    }

    /**
     * Copies past orders (what each customer bought, payment, status) out of
     * Nuport's "Export As CSV" file. Starts as a preview that saves nothing so
     * the owner can check the counts, unmatched products and totals first.
     */
    protected function importNuportOrdersAction(): Action
    {
        $canImport = fn (): bool => (bool) (auth()->user()?->canPerformModelAbility('create', Order::class)
            && auth()->user()?->canPerformModelAbility('update', Order::class));

        return Action::make('importNuportOrders')
            ->label(__('Import Orders'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible($canImport)
            ->modalHeading(__('Import Nuport orders'))
            ->modalDescription(__('Past orders from Nuport are copied in as history. Account balances are never changed. Orders still open in Nuport can come in as live orders.'))
            ->modalSubmitActionLabel(__('Start'))
            // fillForm() replaces the fields' own defaults, so they are repeated here:
            // the dialog must open as a preview, with open orders coming in as live orders.
            ->fillForm(fn (): array => [
                'sku_map' => $this->rememberedSkuMap(),
                'create_missing' => false,
                'open_live' => true,
                'deduct_stock' => true,
                'preview_only' => true,
            ])
            ->schema([
                FileUpload::make('csv')
                    ->label(__('Nuport orders CSV'))
                    ->disk('local')
                    ->directory('imports/nuport-orders')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                    ->required()
                    ->infoTip(__('In Nuport open Orders, then Action, then Export As CSV. Uploading a newer export again never duplicates orders.')),
                Textarea::make('sku_map')
                    ->label(__('SKU mapping'))
                    ->rows(5)
                    ->placeholder("NUPORT-SKU = ERP-SKU\nNUPORT-SKU = ERP-SKU")
                    ->infoTip(__('One line per Nuport SKU the ERP does not have: Nuport SKU, an equals sign, then the SKU of the ERP product or variant. It is remembered for the next import.')),
                Toggle::make('create_missing')
                    ->label(__('Create missing products'))
                    ->infoTip(__('A product no SKU or mapping finds is created inactive with stock 0 and cost price 0, so no order is skipped. Set the cost price in the product afterwards.'))
                    ->default(false),
                Toggle::make('open_live')
                    ->label(__('Bring open orders in as live orders'))
                    ->infoTip(__('An order Nuport still has approved or processing, with no courier parcel yet, comes in as a live order: it takes stock and you ship it from the ERP. Stock can go below zero; the result lists the products that are short. Turn off to bring it in as history.'))
                    ->default(true),
                Toggle::make('deduct_stock')
                    ->label(__('Take the imported orders out of stock'))
                    ->infoTip(__('The stock in the ERP is the old total, from before these orders, so the Confirmed, Processing and Completed orders come off it. Cancelled and returned orders do not. You can preview or take it back later with "Stock for imported orders".'))
                    ->default(true),
                Toggle::make('preview_only')
                    ->label(__('Preview only (save nothing)'))
                    ->infoTip(__('Turn this off to save the orders.'))
                    ->default(true),
            ])
            ->action(function (array $data, NuportOrderImportService $service) use ($canImport): void {
                abort_unless($canImport(), 403);

                $file = is_array($data['csv'] ?? null) ? reset($data['csv']) : ($data['csv'] ?? null);

                if (! $file) {
                    return;
                }

                $preview = (bool) ($data['preview_only'] ?? true);
                $skuMap = trim((string) ($data['sku_map'] ?? ''));

                try {
                    $report = $service->run(
                        Storage::disk('local')->path($file),
                        dryRun: $preview,
                        skuMap: $skuMap,
                        createMissing: (bool) ($data['create_missing'] ?? false),
                        openAsLive: (bool) ($data['open_live'] ?? false),
                        deductStock: (bool) ($data['deduct_stock'] ?? false),
                    );
                    $this->rememberSkuMap($skuMap);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(__('Nuport import failed'))
                        ->body(collect($exception->errors())->flatten()->implode(' '))
                        ->danger()
                        ->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($file);
                }

                $notification = Notification::make()
                    ->title($preview ? __('Nuport import preview') : __('Nuport orders imported'))
                    ->body(new HtmlString(collect($service->summary($report))->map(fn (string $line): string => e($line))->implode('<br>')))
                    ->persistent();

                if ($preview || $report['errors'] !== []) {
                    $notification->warning();
                } else {
                    $notification->success();
                }

                $notification->send();
            });
    }

    /**
     * Takes the orders already imported from Nuport out of stock (owner request 2026-11-14): the ERP's stock is the old
     * total, so every imported order must come off it. Starts as a preview that saves nothing and lists the products
     * that would go below zero; the same dialog takes an earlier deduction back.
     */
    protected function deductNuportStockAction(): Action
    {
        $canImport = fn (): bool => (bool) (auth()->user()?->canPerformModelAbility('create', Order::class)
            && auth()->user()?->canPerformModelAbility('update', Order::class));

        return Action::make('deductNuportStock')
            ->label(__('Stock for imported orders'))
            ->icon('heroicon-o-archive-box-arrow-down')
            ->color('gray')
            ->visible($canImport)
            ->modalHeading(__('Stock for imported orders'))
            ->modalSubmitActionLabel(__('Start'))
            // fillForm() replaces the fields' own defaults, so the remembered list is repeated here.
            ->fillForm(fn (): array => ['gross' => false, 'undo' => false, 'preview_only' => true, 'skip_skus' => $this->rememberedStockSkip()])
            ->schema([
                Textarea::make('skip_skus')
                    ->label(__('Stock already counted (leave these products alone)'))
                    ->rows(3)
                    ->placeholder("ZMS608\nZMS606")
                    ->infoTip(__('Some products\' stock in the ERP is already the figure left after the old sales (for example a stock you counted or corrected to match your sheet). Type their SKU here, one per line or separated by commas, and the old orders are not taken out of them again. Every other product is taken out. A variation\'s SKU leaves only that colour alone. Remembered for the next time.')),
                Toggle::make('gross')
                    ->label(__('Also take the returned, cancelled or damaged pieces'))
                    ->infoTip(__('Nuport lists pieces of a delivered order as cancelled, returned or damaged. By default they are not taken out of stock. Turn this on to take the whole ordered quantity out.'))
                    ->default(false),
                Toggle::make('undo')
                    ->label(__('Take back an earlier deduction'))
                    ->infoTip(__('Removes exactly the stock movements this action made earlier, and nothing else.'))
                    ->default(false),
                Toggle::make('preview_only')
                    ->label(__('Preview only (save nothing)'))
                    ->infoTip(__('Turn this off to save. An order that was already taken out of stock is never taken out twice.'))
                    ->default(true),
            ])
            ->action(function (array $data, NuportHistoryStockService $service) use ($canImport): void {
                abort_unless($canImport(), 403);

                $preview = (bool) ($data['preview_only'] ?? true);
                $gross = (bool) ($data['gross'] ?? false);
                $service->skipping($this->rememberStockSkip((string) ($data['skip_skus'] ?? '')));

                if ($data['undo'] ?? false) {
                    $plan = $service->undoPlan();
                    $replace = ['movements' => $plan['movements'], 'pieces' => $plan['pieces']];
                    $lines = [$preview
                        ? __(':movements stock movements (:pieces pieces) made by this action would be taken back.', $replace)
                        : __(':movements stock movements (:pieces pieces) made by this action were taken back.', $replace)];

                    if (! $preview) {
                        $service->undo();
                    }
                } else {
                    $lines = $service->summary($service->plan($gross), $preview, cli: false);

                    if (! $preview) {
                        $done = $service->apply($gross);
                        $lines[] = __(':orders orders, :movements stock movements, :pieces pieces taken out of stock.', [
                            'orders' => $done['orders'],
                            'movements' => $done['movements'],
                            'pieces' => $done['pieces'],
                        ]);

                        foreach ($done['failed'] as $orderId => $message) {
                            $lines[] = __('Order #:id was not changed: :message', ['id' => $orderId, 'message' => Str::limit($message, 120)]);
                        }
                    }
                }

                $notification = Notification::make()
                    ->title($preview ? __('Stock preview for imported orders') : __('Stock for imported orders updated'))
                    ->body(new HtmlString(collect($lines)->map(fn (string $line): string => e($line))->implode('<br>')))
                    ->persistent();

                if (! ($data['undo'] ?? false)) {
                    // The notification shows only the first products: the whole list opens in a spreadsheet.
                    $notification->actions([
                        Action::make('stockList')
                            ->label(__('Download the full list (CSV)'))
                            ->url(route('orders.nuport-stock-list', array_filter(['gross' => $gross ? 1 : null])), shouldOpenInNewTab: true)
                            ->button(),
                    ]);
                }

                $preview ? $notification->warning() : $notification->success();
                $notification->send();
            });
    }

    protected function rememberedStockSkip(): string
    {
        $key = NuportHistoryStockService::skipSettingKey();

        return $key ? (string) AppSetting::getValue($key, '') : '';
    }

    /**
     * Keeps the "already counted" list for the next time and hands back the SKUs to use now.
     *
     * @return list<string>
     */
    protected function rememberStockSkip(string $text): array
    {
        $key = NuportHistoryStockService::skipSettingKey();
        $clean = NuportHistoryStockService::cleanSkuText($text);

        if ($key && $clean !== NuportHistoryStockService::cleanSkuText($this->rememberedStockSkip())) {
            AppSetting::setValue($key, $clean);
        }

        return NuportHistoryStockService::parseSkus($clean);
    }

    /** The SKU mapping last used for this company, so the next import starts with it. */
    protected function skuMapSettingKey(): ?string
    {
        $companyId = app(CompanyContext::class)->company()?->getKey();

        return $companyId ? 'nuport_import_sku_map_'.$companyId : null;
    }

    protected function rememberedSkuMap(): string
    {
        $key = $this->skuMapSettingKey();

        return $key ? (string) AppSetting::getValue($key, '') : '';
    }

    protected function rememberSkuMap(string $skuMap): void
    {
        $key = $this->skuMapSettingKey();

        if ($key && $skuMap !== $this->rememberedSkuMap()) {
            AppSetting::setValue($key, $skuMap);
        }
    }

    /**
     * Order-status quick-filter tabs above the table (Nuport-style order
     * dashboard): "All" plus one tab per Order::STATUSES value, each showing
     * a live count and scoping the list to that status when clicked. The
     * Status column filter in OrdersTable is kept so dashboard "see all"
     * deep links (?filters[status]=…) and filter-combining still work.
     */
    public function getTabs(): array
    {
        $counts = Order::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $tabs = [
            'all' => Tab::make(__('All'))->badge($counts->sum()),
        ];

        // Right after "All", and only while there is something to look at (owner request 2026-12-25).
        $duplicates = $this->duplicateOrderIds();

        if ($duplicates !== [] || $this->activeTab === self::TAB_DUPLICATES) {
            $tabs[self::TAB_DUPLICATES] = Tab::make(__('Possible duplicates'))
                ->icon('heroicon-m-document-duplicate')
                ->badge(count($duplicates))
                ->badgeColor('danger')
                ->extraAttributes(['class' => 'zz-ol-dup-tab'])
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereKey($this->duplicateOrderIds()));
        }

        foreach (Order::STATUSES as $value => $label) {
            $tabs[$value] = Tab::make(__($label))
                ->badge($counts->get($value, 0))
                ->badgeColor(self::statusTabColor($value))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $value));
        }

        return $tabs;
    }

    /** @return list<int> */
    protected function duplicateOrderIds(): array
    {
        $context = app(CompanyContext::class);
        // "All companies" (a super admin) shows every company's orders, so it looks in all of them.
        $companyIds = $context->isAllCompanies() ? Company::query()->pluck('id')->all() : array_filter([$context->company()?->getKey()]);

        return $companyIds === [] ? [] : app(DuplicateOrderService::class)->ids($companyIds);
    }

    protected static function statusTabColor(string $status): string
    {
        return match ($status) {
            Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED => 'success',
            Order::STATUS_PROCESSING => 'warning',
            Order::STATUS_CANCELLED, Order::STATUS_RETURNED => 'danger',
            default => 'gray',
        };
    }
}
