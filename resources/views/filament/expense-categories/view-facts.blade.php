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
        <b>{{ \App\Support\LocalTime::date($category->created_at, '—') }}</b>
        <small>{{ \App\Support\LocalTime::time($category->created_at, '—') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Updated') }}</span>
        <b>{{ \App\Support\LocalTime::date($category->updated_at, '—') }}</b>
        <small>{{ \App\Support\LocalTime::time($category->updated_at, '—') }}</small>
    </div>
</div>
