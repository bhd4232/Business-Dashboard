@php
    use App\Filament\Pages\Reports;
    use App\Filament\Resources\Customers\CustomerResource;
    use App\Filament\Resources\Orders\OrderResource;
    use App\Filament\Resources\Purchases\PurchaseResource;
    use App\Services\CompanyContext;
    use Filament\Support\Icons\Heroicon;

    $context = app(CompanyContext::class);
    $company = $context->isAllCompanies() ? null : $context->company();
    $companyName = $company?->name ?? __('All companies');
    $userName = trim((string) (auth()->user()?->name ?? ''));
    $firstName = $userName !== '' ? (preg_split('/\s+/', $userName)[0] ?? $userName) : __('there');

    $links = [];

    if (OrderResource::canViewAny()) {
        $links[] = [OrderResource::getUrl(), __('Orders'), Heroicon::OutlinedShoppingCart];
    }

    if (PurchaseResource::canViewAny()) {
        $links[] = [PurchaseResource::getUrl(), __('Purchases'), Heroicon::OutlinedTruck];
    }

    if (CustomerResource::canViewAny()) {
        $links[] = [CustomerResource::getUrl(), __('Customers'), Heroicon::OutlinedUsers];
    }

    if (Reports::canAccess()) {
        $links[] = [Reports::getUrl(), __('Reports'), Heroicon::OutlinedChartBar];
    }
@endphp

<section class="zz-desk-hero" aria-labelledby="zz-desk-heading">
    <div class="zz-desk-main">
        <span class="zz-desk-eyebrow"><i></i>{{ __('Business desk') }}</span>
        <h2 id="zz-desk-heading">{{ __('Welcome back, :name', ['name' => $firstName]) }}</h2>
        <p>
            {{ __('Here is :company today.', ['company' => $companyName]) }}
            <span aria-hidden="true">·</span>
            {{ now()->localFormat('l, d F Y') }}
        </p>
    </div>

    @if (count($links) > 0)
        <nav class="zz-desk-links" aria-label="{{ __('Quick links') }}">
            @foreach ($links as [$url, $label, $icon])
                <a href="{{ $url }}" class="zz-desk-link">
                    <span class="zz-desk-link-icon">
                        <x-filament::icon :icon="$icon" />
                    </span>
                    <span>{{ $label }}</span>
                    <x-filament::icon icon="heroicon-m-chevron-right" class="zz-desk-link-chevron" />
                </a>
            @endforeach
        </nav>
    @endif
</section>
