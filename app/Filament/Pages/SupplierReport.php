<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Reports as ReportsCluster;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\SupplierReportService;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Supplier-wise report: purchase dates, landed cost, sales, damaged and short
 * units, gross and net profit — for one product or all of a supplier's
 * products, with a one-click PDF (SupplierReportService documents the rules).
 */
class SupplierReport extends Page
{
    protected static ?string $cluster = ReportsCluster::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected string $view = 'filament.pages.supplier-report';

    #[Url(as: 'supplier', except: '')]
    public string $supplierId = '';

    #[Url(as: 'product', except: '')]
    public string $productId = '';

    #[Url(as: 'date_from', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'date_to', except: '')]
    public string $dateTo = '';

    /** The product whose account the workspace shows; null falls back to the first. */
    #[Url(as: 'account', except: null, history: true)]
    public ?int $selectedProductId = null;

    /** A purchase opened in the workspace; null shows the product account. */
    #[Url(as: 'receipt', except: null, history: true)]
    public ?int $selectedPurchaseId = null;

    public static function getNavigationLabel(): string
    {
        return __('Supplier Report');
    }

    public function getTitle(): string
    {
        return __('Supplier Report');
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-report-detail-page', 'zz-supplier-report-page'];
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->canAccessReports() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedSupplierId(): void
    {
        $this->productId = '';
        $this->resetSelection();
    }

    public function updatedProductId(): void
    {
        $this->resetSelection();
    }

    public function updatedDateFrom(): void
    {
        $this->resetSelection();
    }

    public function updatedDateTo(): void
    {
        $this->resetSelection();
    }

    public function selectProduct(int $productId): void
    {
        $this->selectedProductId = $productId;
        $this->selectedPurchaseId = null;
    }

    public function selectPurchase(int $purchaseId): void
    {
        $this->selectedPurchaseId = $purchaseId;
    }

    public function showProduct(): void
    {
        $this->selectedPurchaseId = null;
    }

    private function resetSelection(): void
    {
        $this->selectedProductId = null;
        $this->selectedPurchaseId = null;
    }

    public function supplierOptions(): array
    {
        return Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function productOptions(): array
    {
        $supplier = $this->supplier();

        return $supplier ? app(SupplierReportService::class)->productOptions($supplier) : [];
    }

    public function report(): ?array
    {
        $supplier = $this->supplier();

        if (! $supplier) {
            return null;
        }

        return app(SupplierReportService::class)->build(
            $supplier,
            $this->date($this->dateFrom),
            $this->date($this->dateTo),
            $this->productId !== '' ? (int) $this->productId : null,
        );
    }

    public function pdfUrl(): ?string
    {
        if (! $this->supplier() || ! (Auth::user()?->canExportReports() ?? false)) {
            return null;
        }

        return route('reports.supplier.pdf', array_filter([
            'supplier' => $this->supplierId,
            'product' => $this->productId,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
        ], fn (string $value): bool => $value !== ''));
    }

    /** The dark identity band labels the chosen filter range, not the purchase dates. */
    public function periodLabel(): ?string
    {
        $from = $this->date($this->dateFrom);
        $to = $this->date($this->dateTo);

        if (! $from && ! $to) {
            return null;
        }

        return ($from?->localFormat('d M') ?? '—').' – '.($to?->localFormat('d M Y') ?? '—');
    }

    /** Receipt links to the purchase view only when the user may open purchases. */
    public function canOpenPurchase(): bool
    {
        return Auth::user()?->canPerformModelAbility('view', Purchase::class) ?? false;
    }

    public function money(float|int|string|null $amount): string
    {
        return MoneyFormatter::screenCurrency($amount);
    }

    public function number(float|int|string|null $amount): string
    {
        return MoneyFormatter::screenNumber($amount);
    }

    /** The two-letter tile used by the supplier and product rails. */
    /** "1 purchase" / "2 purchases" without a pluralisation key in the language files. */
    public function purchaseCount(int $count): string
    {
        return $this->number($count).' '.($count === 1 ? __('purchase') : __('purchases'));
    }

    public function initials(?string $name): string
    {
        $words = array_values(array_filter(
            preg_split('/\s+/u', trim((string) $name)) ?: [],
            fn (string $word): bool => $word !== '',
        ));

        if ($words === []) {
            return '—';
        }

        if (count($words) === 1) {
            return mb_strtoupper(mb_substr($words[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1));
    }

    private function supplier(): ?Supplier
    {
        return ctype_digit($this->supplierId) ? Supplier::query()->find((int) $this->supplierId) : null;
    }

    private function date(string $value): ?Carbon
    {
        try {
            return $value !== '' ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
