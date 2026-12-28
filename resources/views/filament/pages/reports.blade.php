<x-filament-panels::page>
    @php
        $definition = $this->definition();
        $filters = $this->filters();
        $groups = $this->navigationGroups();
        $activeGroup = $this->activeGroup();
        $activeItems = $groups[$activeGroup]['items'] ?? [];
        $charts = $this->charts();
        $lead = $this->leadMetric();
        $views = $this->notice() === null ? $definition->views() : [];
        $chartRows = \App\Reports\ReportLayout::fullRows($charts);
        $hasFilters = $definition->usesDateRange() || $definition->usesAsOfDate() || $definition->usesSupplier() || $definition->usesProduct();
        $activePreset = \App\Reports\DatePresets::keyFor($filters->from, $filters->to);
    @endphp

    <div class="space-y-6">
        {{-- Pick the report: the group, then the report in it. --}}
        <div class="space-y-3">
            <div class="overflow-x-auto" x-data x-init="const open = $el.querySelector('.fi-active'); if (open) { const past = open.getBoundingClientRect().right - $el.getBoundingClientRect().right; if (past > 0) $el.scrollLeft += past + 24 }">
                <x-filament::tabs :label="__('Report type')" class="min-w-max">
                    @foreach ($groups as $group => $data)
                        <x-filament::tabs.item
                            tag="a"
                            :href="$data['items'][0]['url']"
                            :icon="$data['icon']"
                            :active="$group === $activeGroup"
                        >
                            {{ __($group) }}
                        </x-filament::tabs.item>
                    @endforeach
                </x-filament::tabs>
            </div>

            @if (count($activeItems) > 1)
                <div class="flex flex-wrap gap-2 max-sm:flex-nowrap max-sm:overflow-x-auto max-sm:[&>*]:shrink-0" x-data x-init="const open = $el.querySelector('[data-open]'); if (open) { const past = open.getBoundingClientRect().right - $el.getBoundingClientRect().right; if (past > 0) $el.scrollLeft += past + 24 }">
                    @foreach ($activeItems as $item)
                        <x-filament::button
                            tag="a"
                            size="sm"
                            :data-open="$item['active'] ? '1' : null"
                            :icon="$item['icon']"
                            :color="$item['active'] ? 'primary' : 'gray'"
                            :href="$item['url']"
                        >
                            {{ $item['label'] }}
                        </x-filament::button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Nothing to choose on a report of the figures of now. --}}
        @if ($hasFilters)
            <x-filament::section
                icon="heroicon-o-funnel"
                :heading="\App\Support\InfoTip::heading(__('Report Filters'), __('Choose a report and date range, then apply the filters.'))"
            >
                <x-slot name="afterHeader">
                    <x-filament::badge color="gray" icon="heroicon-m-list-bullet">
                        {{ __(':count rows', ['count' => \App\Support\BanglaDigits::numberFormat($this->activeReportCount())]) }}
                    </x-filament::badge>
                </x-slot>

                @if ($definition->usesDateRange() && ! $definition->usesAsOfDate())
                    <div class="mb-4 flex flex-wrap gap-2 max-sm:flex-nowrap max-sm:overflow-x-auto max-sm:[&>*]:shrink-0" x-data x-init="const open = $el.querySelector('[data-open]'); if (open) { const past = open.getBoundingClientRect().right - $el.getBoundingClientRect().right; if (past > 0) $el.scrollLeft += past + 24 }">
                        @foreach (\App\Reports\DatePresets::all() as $key => $preset)
                            <x-filament::button
                                tag="a"
                                size="sm"
                                :data-open="$activePreset === $key ? '1' : null"
                                :color="$activePreset === $key ? 'primary' : 'gray'"
                                :href="$this->presetUrl($preset['from'], $preset['to'])"
                            >
                                {{ $preset['label'] }}
                            </x-filament::button>
                        @endforeach
                    </div>
                @endif

                {{ $this->filterForm }}

                @if ($definition->usesAsOfDate())
                    <div class="mt-4"><x-info-tip :text="__('This report is a running balance: it adds up everything until the chosen date.')" /></div>
                @endif
            </x-filament::section>
        @endif

        @if ($this->notice())
            <x-filament::section
                icon="heroicon-o-information-circle"
                :heading="$definition->usesProduct() ? __('Choose a product') : __('Choose a supplier')"
            >
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $this->notice() }}</p>
            </x-filament::section>
        @endif

        {{-- The one figure the report is about, large. --}}
        @if ($lead)
            <x-filament::section
                :icon="$lead->icon"
                :icon-color="$lead->tone"
                :heading="\App\Support\InfoTip::heading($lead->label, $lead->hint)"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p @class([
                        'text-4xl font-bold tracking-tight',
                        'text-success-600 dark:text-success-400' => $lead->tone === 'success',
                        'text-danger-600 dark:text-danger-400' => $lead->tone === 'danger',
                        'text-gray-950 dark:text-white' => ! in_array($lead->tone, ['success', 'danger'], true),
                    ])>
                        {{ $lead->formatted(true) }}
                    </p>

                    @if ($lead->subLine(true))
                        <x-filament::badge :color="$lead->tone" size="lg">{{ $lead->subLine(true) }}</x-filament::badge>
                    @endif
                </div>
            </x-filament::section>
        @endif

        <div class="reports-kpis">
            {{ $this->kpisSchema }}
        </div>

        @if (count($this->summaryLines()) > 0)
            <x-filament::section icon="heroicon-o-scale" :heading="$this->summaryTitle()">
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($this->summaryLines() as $line)
                        <div class="py-2">
                            <div @class(['flex items-baseline justify-between gap-4', 'font-semibold' => $line['strong']])>
                                <span>{{ $line['label'] }}</span>
                                <span class="shrink-0 text-end">{{ $this->money($line['value']) }}</span>
                            </div>
                            @if ($line['note'])
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $line['note'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        @if ($charts !== [])
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                @foreach ($charts as $index => $chart)
                    <div @class(['min-w-0', 'lg:col-span-2' => $chartRows[$index]])>
                        @livewire(\App\Livewire\Reports\ReportChartWidget::class, ['chart' => $chart->toArray()], key($this->chartKey($chart)))
                    </div>
                @endforeach
            </div>
        @endif

        @if ($this->breakdowns() !== [])
            {{ $this->breakdownsSchema }}
        @endif

        @if (count($this->totals()) > 0 && $this->activeReportCount() > 0)
            <x-filament::section compact icon="heroicon-o-calculator" :heading="__('Totals')">
                <div class="flex flex-wrap gap-3">
                    @foreach ($this->totals() as $label => $total)
                        <x-filament::badge color="gray" size="lg">
                            {{ $label }}: {{ $total }}
                        </x-filament::badge>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        @if ($views !== [])
            <div class="flex flex-wrap gap-2">
                <x-filament::button tag="a" size="sm" :color="$reportView === null ? 'primary' : 'gray'" :href="$this->viewUrl(null)">
                    {{ $definition->defaultViewLabel() }}
                </x-filament::button>

                @foreach ($views as $key => $label)
                    <x-filament::button tag="a" size="sm" :color="$reportView === $key ? 'primary' : 'gray'" :href="$this->viewUrl($key)">
                        {{ $label }}
                    </x-filament::button>
                @endforeach
            </div>
        @endif

        {{ $this->table }}
    </div>
</x-filament-panels::page>
