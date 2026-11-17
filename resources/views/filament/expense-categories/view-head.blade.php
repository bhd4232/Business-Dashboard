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
        <p class="zz-pd-sub">{{ __('Slug') }}: {{ $category->slug }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $category->is_active ? 'ok' : 'bad' }}">{{ $category->is_active ? __('Active') : __('Inactive') }}</span>
            <span class="zz-pd-chip">{{ __('Created') }} {{ $category->created_at?->format('d M Y') ?: '—' }}</span>
        </div>
    </div>
</div>
