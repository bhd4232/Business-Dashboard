<x-filament-panels::page>
    <x-settings.shell>
        <x-settings.hero
            icon="heroicon-o-circle-stack"
            :eyebrow="__('Settings · Safety')"
            :title="__('Backups')"
            :description="__('Database and full-app backups on this server, plus the optional Google Drive copy. A backup is only useful after a restore has been tested; the restore command is shown beside each file.')"
            :chips="[
                ['label' => $googleDriveEnabled ? __('Google Drive on') : __('Google Drive off'), 'tone' => $googleDriveEnabled ? 'ok' : 'neutral'],
                ['label' => $googleDriveAutoUpload ? __('Auto-upload on') : __('Manual upload'), 'tone' => $googleDriveAutoUpload ? 'ok' : 'neutral'],
            ]"
        />

        {{ $this->content }}
    </x-settings.shell>
</x-filament-panels::page>
