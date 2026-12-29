@php
    use App\Models\InvestmentDocument;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->label ?: InvestmentDocument::categoryLabel((string) $record->category) }}</b>
            <span>{{ InvestmentDocument::categoryLabel((string) $record->category) }}</span>
        </div>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Uploaded by') }} {{ $record->uploadedBy?->name ?: '—' }}</span>
        <span>{{ $record->created_at?->localFormat('d M Y') ?: '—' }}</span>
    </div>
</div>
