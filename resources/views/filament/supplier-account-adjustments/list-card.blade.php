@php
    use App\Models\SupplierAccountAdjustment;
    use App\Support\Lang;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;
@endphp

<x-record-card :title="$record->supplier?->name ?? '—'" :sub="LocalTime::date($record->entry_date)">
    <x-slot:aside>
        <x-filament::badge color="gray">{{ __(Lang::map(SupplierAccountAdjustment::TYPES)[$record->type] ?? $record->type) }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-body">{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</div>
    @if ($record->note)
        <div class="zz-rcard-note">{{ \Illuminate\Support\Str::limit($record->note, 120) }}</div>
    @endif
    @if ($record->trashed())
        <div class="zz-rcard-note">{{ __('Moved to trash at') }} {{ LocalTime::dateTime($record->deleted_at) }}</div>
    @endif
</x-record-card>
