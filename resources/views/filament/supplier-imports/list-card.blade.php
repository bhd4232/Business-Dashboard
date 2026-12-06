@php
    use App\Models\SupplierImport;
    use App\Support\Lang;

    $items = count($record->payload['items'] ?? []);
    $status = match ($record->status) {
        SupplierImport::STATUS_PENDING => __('Waiting for review'),
        SupplierImport::STATUS_IMPORTED => __('Imported'),
        SupplierImport::STATUS_DISCARDED => __('Discarded'),
        default => $record->status,
    };
    $tone = match ($record->status) {
        SupplierImport::STATUS_IMPORTED => 'ok',
        SupplierImport::STATUS_PENDING => 'warn',
        default => '',
    };
@endphp

<div class="zz-si-card">
    <div class="zz-si-card-top">
        <div class="zz-si-card-identity">
            <b>{{ $record->title ?: __('Untitled product') }}</b>
            <span>{{ __(Lang::map(SupplierImport::SOURCES)[$record->source] ?? $record->source) }} · {{ $record->created_at?->localFormat('d M Y H:i') }}</span>
        </div>
        <span class="zz-si-card-status {{ $tone ? 'zz-si-card-status-'.$tone : '' }}">{{ $status }}</span>
    </div>

    <div class="zz-si-card-meta">
        <span class="zz-si-card-chip">{{ trans_choice(':count item|:count items', $items, ['count' => $items]) }}</span>
    </div>
</div>
