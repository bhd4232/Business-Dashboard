@php
    use App\Filament\Resources\CustomerRiskProfiles\CustomerRiskProfileResource;
    use App\Filament\Resources\CustomerRiskReviews\CustomerRiskReviewResource;
    use App\Models\CustomerRiskProfile;
    use App\Models\CustomerRiskReview;
    use App\Support\Lang;
@endphp

<x-record-card :title="$record->order?->order_number ?? '—'" :sub="$record->customer?->name">
    <x-slot:aside>
        <x-filament::badge :color="CustomerRiskReviewResource::statusColor($record->status)">
            {{ Lang::map(CustomerRiskReview::STATUSES)[$record->status] ?? $record->status }}
        </x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <x-filament::badge :color="CustomerRiskProfileResource::levelColor($record->risk_level)">
            {{ Lang::map(CustomerRiskProfile::LEVELS)[$record->risk_level] ?? $record->risk_level }}
        </x-filament::badge>
        <span>{{ Lang::map(CustomerRiskReview::TYPES)[$record->approval_type] ?? $record->approval_type }}</span>
        <span>{{ $record->created_at?->localFormat('d M Y, h:i A') }}</span>
    </div>
    @if ($record->reason)
        <div class="zz-rcard-note">{{ $record->reason }}</div>
    @endif
</x-record-card>
