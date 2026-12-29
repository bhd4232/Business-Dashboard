@php
    use App\Models\FormLead;
    use App\Support\PhoneLinks;

    $form = $record;
    $tone = match ($form->status) {
        FormLead::STATUS_ABANDONED => 'warn',
        FormLead::STATUS_CONTACTED => 'info',
        FormLead::STATUS_CONVERTED => 'ok',
        FormLead::STATUS_SPAM => 'bad',
        default => 'plain',
    };
    $contacts = collect([$form->phone, $form->email])->filter()->reject(fn (string $value): bool => $value === $form->displayName());
@endphp

<div class="zz-lead-card">
    <div class="zz-lead-card-top">
        <div class="zz-lead-card-identity">
            <b>{{ $form->displayName() }}</b>
            @if ($contacts->isNotEmpty())
                <span>{{ $contacts->implode(' · ') }}</span>
            @endif
        </div>
        @if ($form->trashed())
            <span class="zz-lead-card-status zz-lead-card-status-bad">{{ __('Deleted') }}</span>
        @else
            <span class="zz-lead-card-status zz-lead-card-status-{{ $tone }}">{{ __(FormLead::STATUSES[$form->status] ?? (string) $form->status) }}</span>
        @endif
    </div>

    <div class="zz-lead-card-party">
        <span>{{ $form->formLabel() }}</span>
        @if ($form->product_name)
            <span>· {{ $form->product_name }}</span>
        @endif
        <span>· {{ \App\Support\BanglaDigits::localize($form->updated_at?->diffForHumans() ?? '') }}</span>
    </div>

    @if ($form->known_customer || filled($form->note))
        <div class="zz-lead-card-meta">
            @if ($form->known_customer)
                <span class="zz-lead-card-chip">{{ __('Already a customer or lead') }}</span>
            @endif
            @if (filled($form->note))
                <span class="zz-lead-card-chip">{{ \Illuminate\Support\Str::limit($form->note, 80) }}</span>
            @endif
        </div>
    @endif
</div>
