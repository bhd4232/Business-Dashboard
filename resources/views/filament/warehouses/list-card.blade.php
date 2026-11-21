@php
    use Illuminate\Support\Str;

    $warehouse = $record;
@endphp

<div class="zz-warehouse-card">
    <div class="zz-warehouse-card-top">
        <div class="zz-warehouse-card-media">
            <x-filament::icon icon="heroicon-o-building-storefront" class="h-5 w-5" />
        </div>
        <div class="zz-warehouse-card-identity">
            <b>{{ $warehouse->name }}</b>
            <span>{{ __('Code') }}: {{ $warehouse->code }}</span>
            @if ($warehouse->address)
                <span>{{ Str::limit($warehouse->address, 90) }}</span>
            @endif
        </div>
        <span class="zz-warehouse-card-status {{ $warehouse->is_active ? 'zz-warehouse-card-status-ok' : '' }}">{{ $warehouse->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    <div class="zz-warehouse-card-meta">
        @if ($warehouse->is_default)
            <span class="zz-warehouse-card-chip zz-warehouse-card-chip-default">{{ __('Default') }}</span>
        @endif
        @if ($warehouse->contact_person)
            <span>{{ $warehouse->contact_person }}</span>
        @endif
        @if ($warehouse->phone)
            <span>{{ $warehouse->phone }}</span>
        @endif
    </div>

    @if ($warehouse->trashed())
        <div class="zz-warehouse-card-trash">{{ __('Moved to trash at') }} {{ $warehouse->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
