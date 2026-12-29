@php
    $who = $record->phone ?: ($record->email ?: ($record->ip_address ?: $record->address));
@endphp

<x-record-card :title="$who ?: '—'" :sub="$record->company?->name ?? __('All Companies')">
    <x-slot:aside>
        <x-filament::badge :color="$record->is_active ? 'danger' : 'gray'">{{ $record->is_active ? __('Active') : __('Inactive') }}</x-filament::badge>
    </x-slot:aside>
    @if ($record->reason)
        <div class="zz-rcard-body">{{ $record->reason }}</div>
    @endif
    <div class="zz-rcard-meta">
        <span>{{ $record->created_at?->localFormat('d M Y') }}</span>
    </div>
</x-record-card>
