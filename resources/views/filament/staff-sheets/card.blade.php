@php
    use App\Filament\Resources\StaffSheets\StaffSheetResource;
    use App\Models\StaffSheet;
    use App\Support\LocalTime;
@endphp

<x-record-card :title="$record->title" :sub="StaffSheetResource::size($record)">
    <x-slot:aside>
        <x-filament::badge color="gray">{{ __(StaffSheet::VISIBILITIES[$record->visibility] ?? $record->visibility) }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-note">{{ implode(' · ', array_filter([$record->owner?->name, __('Last saved').' '.LocalTime::todayOrDateTime($record->updated_at)])) }}</div>
    @if ($record->trashed())
        <div class="zz-rcard-note">{{ __('Moved to trash at') }} {{ LocalTime::dateTime($record->deleted_at) }}</div>
    @endif
</x-record-card>
