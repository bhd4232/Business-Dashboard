<?php

namespace App\Services\Investment;

use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Where an investor's money goes when the office adds the investor from the app (owner 2026-12-17):
 * "কোন গ্রুপে বা কোন project-এ add করতে চাই, সেটা add করার সময়ই দেওয়া বাধ্যতামূলক", with the money.
 *
 * Nothing new: the web's own two ways, with their own rules.
 * - A group: Investor groups → a group → Members → Add member (InvestorGroupService::addMember), only while the group is Open.
 * - A project not in a group: Projects → a project → Investments → New (InvestmentsRelationManager), only while the
 *   project is Open or Running and its investment window (when it has one) is still open. Money after a closed
 *   window needs the override reason, which stays on the web.
 *
 * "The money has not arrived yet" waits on Money to confirm, as on the web; while IMS is on, a new investor's money
 * also waits for a verified KYC (InvestorGroupService / Investment::booted do that themselves).
 *
 * A place is written "group:<id>" or "project:<id>".
 */
class InvestorPlacementService
{
    public function __construct(
        protected InvestorGroupService $groups,
        protected InvestmentLedgerService $ledger,
    ) {}

    /**
     * The places of the current company an investor can be put in now, groups first.
     *
     * @return list<array{key: string, kind: string, label: string}>
     */
    public function choices(): array
    {
        $groups = InvestorGroup::query()->where('status', InvestorGroup::STATUS_OPEN)->orderBy('group_code')->get()
            ->map(fn (InvestorGroup $group): array => ['key' => 'group:'.$group->getKey(), 'kind' => 'group', 'label' => $this->label($group)]);

        $projects = InvestmentProject::query()->ungrouped()->whereIn('status', ['open', 'running'])->orderByDesc('id')->get()
            ->filter(fn (InvestmentProject $project): bool => $this->projectTakesMoney($project))
            ->map(fn (InvestmentProject $project): array => ['key' => 'project:'.$project->getKey(), 'kind' => 'project', 'label' => $this->label($project)]);

        return [...$groups->values()->all(), ...$projects->values()->all()];
    }

    /** The group or project a key names, in the current company, or a refusal saying why it cannot take money now. */
    public function resolve(?string $key): InvestorGroup|InvestmentProject
    {
        [$kind, $id] = array_pad(explode(':', (string) $key, 2), 2, '');

        $place = match ($kind) {
            'group' => ctype_digit($id) ? InvestorGroup::query()->find((int) $id) : null,
            'project' => ctype_digit($id) ? InvestmentProject::query()->find((int) $id) : null,
            default => null,
        };

        if ($place === null) {
            throw ValidationException::withMessages(['place' => __('Choose the group or project the investor joins.')]);
        }

        if ($place instanceof InvestorGroup && ! $place->isOpen()) {
            throw ValidationException::withMessages(['place' => __('New members can be added only while the group is Open.')]);
        }

        if ($place instanceof InvestmentProject && ($place->isGrouped() || ! in_array($place->status, ['open', 'running'], true) || ! $this->projectTakesMoney($place))) {
            throw ValidationException::withMessages(['place' => __('This project does not take new money now. Choose an open group or project.')]);
        }

        return $place;
    }

    /**
     * Puts the money in, as the web does.
     *
     * @param  array{amount: mixed, invested_at: string, payment_method: string, payment_reference?: ?string, pending?: bool}  $data
     */
    public function place(Investor $investor, InvestorGroup|InvestmentProject $place, array $data, User $by): InvestorGroupMember|Investment
    {
        $fields = [
            'amount' => $data['amount'],
            'invested_at' => $data['invested_at'],
            'payment_method' => $data['payment_method'],
            'payment_reference' => filled($data['payment_reference'] ?? null) ? trim((string) $data['payment_reference']) : null,
            'pending' => (bool) ($data['pending'] ?? false),
        ];

        if ($place instanceof InvestorGroup) {
            return $this->groups->addMember($place, $investor, $fields, $by);
        }

        $pending = $fields['pending'];
        unset($fields['pending']);

        $investment = Investment::query()->create([
            ...$fields,
            'company_id' => $place->company_id,
            'project_id' => $place->getKey(),
            'investor_id' => $investor->getKey(),
            'received_by' => $by->getKey(),
            'status' => $pending ? Investment::STATUS_PENDING : Investment::STATUS_ACTIVE,
        ]);

        $this->ledger->recordInvestmentReceived($investment);

        return $investment->refresh();
    }

    /** "G-003 — Group-3", "P-0012 — Phone import". */
    public function label(Model $place): string
    {
        return $place instanceof InvestorGroup
            ? trim($place->group_code.' — '.$place->name, ' —')
            : trim($place->project_code.' — '.$place->name, ' —');
    }

    /** A project with an investment window takes money only while it is open (a later one needs the web's override). */
    protected function projectTakesMoney(InvestmentProject $project): bool
    {
        return ! $project->investment_closes_at || $project->isWithinInvestmentWindow();
    }
}
