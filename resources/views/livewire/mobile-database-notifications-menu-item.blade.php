<x-filament::dropdown.list.item
    class="zz-mobile-notifications-item"
    wire:poll.visible.15s="$refresh"
    icon="heroicon-o-bell"
    :badge="$unreadCount ?: null"
    :aria-label="$unreadCount
        ? __('Open notifications (:count unread)', ['count' => $unreadCount])
        : __('Open notifications')"
    x-on:click="$dispatch('open-modal', { id: 'database-notifications' })"
>
    {{ __('Notifications') }}
</x-filament::dropdown.list.item>
