@php
    $notice = \App\Filament\Resources\CourierWebhookLogs\CourierWebhookLogResource::logNotice();
@endphp

@if ($notice)
    <div
        class="flex items-start gap-3 rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm leading-5 text-warning-900 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-200"
        role="alert"
        data-zz-webhook-notice
    >
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mt-0.5 h-5 w-5 flex-none" />
        <p class="m-0">{{ $notice }}</p>
    </div>
@endif
