{{--
    Atlas pulse band for Supplier account entries. The big figure follows the
    picked entry type; picking another type moves the highlight and filters the
    ledger below. The company-colour panel shows the latest entry for the
    current view and opens the new-entry form.
--}}
@php
    use App\Models\SupplierAccountAdjustment;
    use App\Support\BanglaDigits;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $number = fn (int $value): string => BanglaDigits::numberFormat($value);
    $active = array_key_exists((string) $active, SupplierAccountAdjustment::TYPES) ? $active : 'all';

    $segments = [
        'cash' => ['label' => __(Lang::map(SupplierAccountAdjustment::TYPES)[SupplierAccountAdjustment::TYPE_CASH]), 'tone' => 'cash', 'count' => (int) ($counts['cash'] ?? 0)],
        'shipping' => ['label' => __(Lang::map(SupplierAccountAdjustment::TYPES)[SupplierAccountAdjustment::TYPE_SHIPPING]), 'tone' => 'shipping', 'count' => (int) ($counts['shipping'] ?? 0)],
        'ad_cost' => ['label' => __(Lang::map(SupplierAccountAdjustment::TYPES)[SupplierAccountAdjustment::TYPE_AD_COST]), 'tone' => 'ad-cost', 'count' => (int) ($counts['ad_cost'] ?? 0)],
    ];

    $big = $active === 'all' ? (int) ($counts['all'] ?? 0) : (int) ($counts[$active] ?? 0);

    $supplierLine = (int) $suppliers === 1
        ? __('from :count supplier', ['count' => $number((int) $suppliers)])
        : __('from :count suppliers', ['count' => $number((int) $suppliers)]);

    $caption = match ($active) {
        'cash' => e($segments['cash']['label']),
        'shipping' => e($segments['shipping']['label']),
        'ad_cost' => e($segments['ad_cost']['label']),
        default => e(__('entries')).'<br>'.e($supplierLine),
    };

    $latestType = $latest
        ? __(Lang::map(SupplierAccountAdjustment::TYPES)[$latest->type] ?? $latest->type)
        : null;
@endphp

<section class="zz-atlas-hero zz-sae-hero" aria-labelledby="zz-sae-pulse">
    <div class="zz-atlas-pulse">
        <div class="zz-atlas-hero-top">
            <span class="zz-atlas-eyebrow"><i></i>{{ __('Purchasing · Account entries') }}</span>
            <h2 id="zz-sae-pulse" class="sr-only">{{ __('Account entry summary') }}</h2>
            <x-info-tip :text="__('Click a type to filter the entries.')" />
        </div>

        <div class="zz-atlas-figure">
            <button
                type="button"
                class="zz-atlas-total"
                wire:click="selectType(null)"
                title="{{ __('Show all entries') }}"
                aria-label="{{ __('Show all entries') }}: {{ $number((int) $counts['all']) }}"
            >
                <b>{{ $number($big) }}</b>
                <span>{!! $caption !!}</span>
            </button>
        </div>

        <div class="zz-atlas-pipe" aria-hidden="true">
            @foreach ($segments as $key => $segment)
                @continue($segment['count'] === 0)
                <i
                    class="is-{{ $segment['tone'] }} {{ $active === 'all' || $active === $key ? '' : 'is-dim' }}"
                    style="width: {{ round(($segment['count'] / max(1, (int) $counts['all'])) * 100, 3) }}%"
                ></i>
            @endforeach
        </div>

        <div class="zz-atlas-legend" role="group" aria-label="{{ __('Entries by type') }}">
            <button
                type="button"
                class="zz-atlas-leg is-all {{ $active === 'all' ? 'is-active' : '' }}"
                wire:click="selectType(null)"
                aria-pressed="{{ $active === 'all' ? 'true' : 'false' }}"
            >
                <i></i>
                <span>{{ __('All entries') }}</span>
                <b>{{ $number((int) $counts['all']) }}</b>
            </button>

            @foreach ($segments as $key => $segment)
                <button
                    type="button"
                    class="zz-atlas-leg is-{{ $segment['tone'] }} {{ $active === $key ? 'is-active' : '' }}"
                    wire:click="selectType('{{ $key }}')"
                    aria-pressed="{{ $active === $key ? 'true' : 'false' }}"
                >
                    <i></i>
                    <span>{{ $segment['label'] }}</span>
                    <b>{{ $number($segment['count']) }}</b>
                </button>
            @endforeach
        </div>
    </div>

    <div class="zz-atlas-money zz-sae-latest">
        <span class="zz-atlas-money-eyebrow">{{ __('Latest entry') }}</span>
        <b class="zz-atlas-money-amount">{{ $latest ? MoneyFormatter::screenCurrency((float) $latest->amount) : '—' }}</b>
        <span class="zz-atlas-money-note">
            {{ $latest?->supplier?->name ?? __('No entries yet') }}@if ($latestType) · {{ $latestType }} @endif
        </span>
        <div class="zz-atlas-money-foot">
            <div>
                <span>{{ __('Entry date') }}</span>
                <b>{{ $latest?->entry_date?->localFormat('d M Y') ?? '—' }}</b>
            </div>
            <button type="button" class="zz-atlas-money-cta" wire:click="mountAction('create')">
                {{ __('New entry') }} <span aria-hidden="true">→</span>
            </button>
        </div>
    </div>
</section>
