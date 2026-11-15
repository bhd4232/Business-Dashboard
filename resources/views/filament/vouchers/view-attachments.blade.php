@php
    $d = \App\Filament\Resources\Vouchers\Support\VoucherViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-vd-card">
    <h3 class="zz-vd-h">
        <x-filament::icon icon="heroicon-o-paper-clip" class="zz-vd-hi" />
        {{ __('Attachments') }}
        @if ($d['attachments'] !== [])
            <span class="zz-vd-count">{{ count($d['attachments']) }}</span>
        @endif
    </h3>

    @if ($d['attachments'] !== [])
        <ul class="zz-vd-attachments">
            @foreach ($d['attachments'] as $attachment)
                <li>
                    <x-filament::icon icon="heroicon-o-document" class="zz-vd-attach-icon" />
                    <span class="zz-vd-attach-name">{{ $attachment['label'] }}</span>
                    @if ($attachment['type'])
                        <span class="zz-vd-attach-type">{{ $attachment['type'] }}</span>
                    @endif
                    <a href="{{ $attachment['url'] }}" class="zz-vd-attach-download">
                        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-4 w-4" />
                        {{ __('Download') }}
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <p class="zz-vd-empty">{{ __('No attachments.') }}</p>
    @endif
</div>
