@php
    $category = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-expense-category-media">
        <x-filament::icon icon="heroicon-o-tag" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Expense category') }}</p>
        <h2>{{ $category->name }}</h2>
        @if (! $category->is_active)
            <div class="zz-pd-chips"><span class="zz-pd-chip zz-pd-chip-bad">{{ __('Inactive') }}</span></div>
        @endif
    </div>
</div>
