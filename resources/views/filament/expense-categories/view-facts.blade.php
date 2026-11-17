@php
    $category = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Status') }}</span>
        <b>{{ $category->is_active ? __('Active') : __('Inactive') }}</b>
        <small>{{ __('Expense category') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Slug') }}</span>
        <b>{{ $category->slug }}</b>
        <small>{{ __('Unique reference') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Created') }}</span>
        <b>{{ $category->created_at?->format('d M Y') ?: '—' }}</b>
        <small>{{ $category->created_at?->format('H:i') ?: '—' }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Updated') }}</span>
        <b>{{ $category->updated_at?->format('d M Y') ?: '—' }}</b>
        <small>{{ $category->updated_at?->format('H:i') ?: '—' }}</small>
    </div>
</div>
