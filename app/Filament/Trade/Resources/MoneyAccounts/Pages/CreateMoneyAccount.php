<?php

namespace App\Filament\Trade\Resources\MoneyAccounts\Pages;

use App\Filament\Trade\Resources\MoneyAccounts\MoneyAccountResource;
use App\Services\TradeMoneyAccountService;
use Filament\Resources\Pages\CreateRecord;

class CreateMoneyAccount extends CreateRecord
{
    protected static string $resource = MoneyAccountResource::class;

    public function getTitle(): string
    {
        return __('New account');
    }

    protected static bool $canCreateAnother = false;

    /** Only the manual kinds; the balance starts at the opening money (Account::syncCurrentBalance()); shared with the app (TradeMoneyAccountService). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return app(TradeMoneyAccountService::class)->newAccountData($data);
    }

    protected function getRedirectUrl(): string
    {
        return MoneyAccountResource::getUrl('index');
    }
}
