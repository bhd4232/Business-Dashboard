<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Trade Portal's cash box and bank accounts (MoneyAccountResource): the
 * ERP's own money accounts (cash, bank, mobile banking; never the system
 * accounts). Shared by the web pages and the app's Manager portal
 * (/api/v1/app/office/trade/accounts), so both add and edit an account the
 * same way: a new account starts with the money in it today
 * (Account::syncCurrentBalance() adds the ledger on top), the kind is fixed
 * once saved, and a system account is never edited here.
 */
class TradeMoneyAccountService
{
    /** @return array<string, string> kind => label, in the portal's language */
    public function typeOptions(): array
    {
        return collect(Account::MANUAL_TYPES)->map(fn (string $label): string => __($label))->all();
    }

    /** @return Collection<int, Account> the list on the page: the manual accounts, by name */
    public function accounts(?string $search = null): Collection
    {
        $search = trim((string) $search);

        return Account::query()
            ->manual()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->get();
    }

    /**
     * What CreateMoneyAccount saves: only a manual kind (else cash), never a
     * system key, and the balance starts at the opening money.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function newAccountData(array $data): array
    {
        $data['type'] = array_key_exists($data['type'] ?? '', $this->typeOptions()) ? $data['type'] : 'cash';
        $data['system_key'] = null;
        $data['current_balance'] = $data['opening_balance'] ?? 0;

        return $data;
    }

    /**
     * The form's checks (MoneyAccountResource::form()): name, kind (new only),
     * the money in it when you started, in use.
     *
     * @return array<string, mixed>
     */
    public function rules(bool $creating): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            ...($creating ? ['type' => ['required', Rule::in(array_keys($this->typeOptions()))]] : []),
            'opening_balance' => ['required', 'numeric'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public function create(array $input): Account
    {
        $data = Validator::make($input, $this->rules(true))->validate();

        return Account::query()->create($this->newAccountData([
            'name' => trim((string) $data['name']),
            'type' => $data['type'],
            'opening_balance' => (float) $data['opening_balance'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]))->refresh();
    }

    /**
     * EditMoneyAccount: name, opening money and "in use"; the kind is not
     * changed (the field is locked on edit). A system account is refused.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(Account $account, array $input): Account
    {
        if ($account->isSystem()) {
            throw ValidationException::withMessages(['account' => __('Permanent system accounts cannot be edited.')]);
        }

        $data = Validator::make($input, $this->rules(false))->validate();

        $account->fill([
            'name' => trim((string) $data['name']),
            'opening_balance' => (float) $data['opening_balance'],
            'is_active' => (bool) ($data['is_active'] ?? $account->is_active),
        ])->save();

        return $account->refresh();
    }
}
