<x-filament-panels::page>
    @php($setLogs = \App\Support\LogCatalog::visible())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-clipboard-document-list"
            :eyebrow="__('Settings · System')"
            :title="__('Logs')"
            :description="__('Every log in one place: one tab per log (SMS, audit, courier, Meta, deploy errors, mobile crashes). Only the logs you may open appear, and each tab is read only when opened.')"
            :chips="[
                ['label' => trans_choice(':count log available|:count logs available', count($setLogs), ['count' => count($setLogs)]), 'tone' => 'info'],
            ]"
        />

        <div class="zz-set-form">
            {{ $this->form }}
        </div>
    </div>
</x-filament-panels::page>
