@php
    $witness = $record;
@endphp

<div class="zz-witness-card zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $witness->name }}</b>
            <span>{{ $witness->signed_date?->localFormat('d M Y') ?: '—' }}</span>
        </div>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ $witness->phone ?: '—' }}</span>
        @if ($witness->address)
            <span>{{ \Illuminate\Support\Str::limit($witness->address, 80) }}</span>
        @endif
    </div>
</div>
