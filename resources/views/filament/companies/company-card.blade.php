@php
    use App\Models\Company;
    use App\Support\CompanyMedia;

    $company = $record;
    $initial = mb_strtoupper(mb_substr((string) $company->name, 0, 1));
    $logo = CompanyMedia::publicUrl($company->logo, $company);
    $stamp = $company->dashboard_color ?: '#F59E0B';
@endphp

<div class="zz-cl-card zz-co-card">
    <div class="zz-cl-top">
        <div class="zz-co-card-id">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="zz-co-card-logo">
            @else
                <span class="zz-co-card-avatar" style="--co: {{ $stamp }}">{{ $initial }}</span>
            @endif
            <div class="zz-cl-identity">
                <b>{{ $company->name }}</b>
                <span>{{ collect([$company->business_type, $company->slug])->filter()->implode(' · ') ?: '—' }}</span>
            </div>
        </div>
        <span class="zz-cl-status {{ $company->is_active ? 'is-ok' : 'is-bad' }}">
            {{ $company->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-cl-line">
        <span class="zz-cl-chip">{{ __('Invoice prefix') }} {{ $company->invoice_prefix }}</span>
        <span>{{ $company->currency }}</span>
        <span>{{ $company->timezone }}</span>
    </div>

    @if ($company->domain)
        <p class="zz-cl-note">
            {{ $company->domain }}
            <span class="zz-co-vmark {{ $company->domain_verified ? 'is-ok' : '' }}">
                {{ $company->domain_verified ? __('Verified') : __('Not verified') }}
            </span>
        </p>
    @endif
</div>
