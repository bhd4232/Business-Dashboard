<?php

namespace App\Filament\Reseller\Concerns;

use App\Filament\Reseller\Pages\MyStore;
use App\Support\ResellerStoreSetup;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * A reseller who presses a button that opens or shares their store link (Visit store, Share, Copy link, WhatsApp,
 * Facebook, the QR code) before the minimum store setup is done gets a warning instead (owner request 2026-12-10).
 * `ResellerStoreSetup::mandatory()` holds what the minimum is. The page needs a `reseller()` method (Customer).
 */
trait WarnsWhenStoreNotSetUp
{
    public function storeIsSetUp(): bool
    {
        return ResellerStoreSetup::ready($this->reseller());
    }

    public function warnStoreNotSetUp(): void
    {
        $missing = ResellerStoreSetup::missing($this->reseller());

        if ($missing === []) {
            return;
        }

        $notification = Notification::make()
            ->warning()
            ->persistent()
            ->title(__('Set up your store first'))
            ->body(__('Before you open or share your store link, please fill in: :parts.', ['parts' => implode(', ', $missing)]));

        if (! $this instanceof MyStore) {
            $notification->actions([
                Action::make('setUpStore')->label(__('Set up now'))->button()->url(MyStore::getUrl()),
            ]);
        }

        $notification->send();
    }
}
