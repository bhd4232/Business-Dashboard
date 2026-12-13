<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Investor groups for the office side of the IMS app (docs/mobile-app/ARCHITECTURE.md O22):
 * the group list with each group's projects for the timeline, and one group with its
 * projects and members. Read only, with the web's permission (`investments.view`), the
 * web's numbers (InvestorGroupResource: active members, active deposits, projects) and
 * the web's staff note about a late cycle (`InvestorGroupResource::cycleNote`).
 * Group notes are staff-only on the web too (the investor portal never shows them).
 */
class OfficeGroupsController extends OfficeRecordsController
{
    /** Projects per group sent for the timeline (newest first, then put in order). */
    public const TIMELINE_PROJECTS = 24;

    public function groups(Request $request): JsonResponse
    {
        $items = $this->eachCompany($request, 'investments.view', fn (Company $company): array => InvestorGroup::query()
            ->withCount(['activeMembers', 'projects', 'members as pending_members_count' => fn ($query) => $query->where('status', InvestorGroupMember::STATUS_PENDING)])
            ->withSum(['members as active_deposits_sum' => fn ($members) => $members->where('status', InvestorGroupMember::STATUS_ACTIVE)], 'amount')
            // The invested sum per project in one query (CEO-029): the Overview card shows it.
            ->with(['projects' => fn ($projects) => $projects->withSum(['investments as invested_sum' => fn ($investments) => $investments->where('status', '!=', Investment::STATUS_PENDING)], 'amount')])
            ->orderByRaw("CASE status WHEN 'running' THEN 0 WHEN 'open' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (InvestorGroup $group): array => [...$this->companyKeys($company), ...$this->groupRow($group)])
            ->all());

        return $items === null ? $this->forbidden() : response()->json(['ok' => true, 'items' => $items]);
    }

    public function group(Request $request, int $company, int $group): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function (Company $company) use ($group): JsonResponse {
            $record = InvestorGroup::query()
                ->withCount(['activeMembers', 'projects', 'members as pending_members_count' => fn ($query) => $query->where('status', InvestorGroupMember::STATUS_PENDING)])
                ->withSum(['members as active_deposits_sum' => fn ($members) => $members->where('status', InvestorGroupMember::STATUS_ACTIVE)], 'amount')
                ->with(['projects.settlement', 'members.investor:id,name,phone,kyc_status'])
                ->findOrFail($group);

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                ...$this->groupRow($record),
                'notes' => $record->notes,
                'opened_on' => $record->opened_on?->toDateString(),
                'closed_on' => $record->closed_on?->toDateString(),
                'close_reason' => $record->close_reason,
                'cycle_note' => InvestorGroupResource::cycleNote($record),
                'projects' => $record->projects->sortByDesc('sequence_in_group')->values()->map(fn (InvestmentProject $project): array => [
                    ...$this->timelineProject($project),
                    'code' => (string) $project->project_code,
                    'invested' => $this->decimal($project->totalInvested()),
                    'company_contribution' => $this->decimal($project->company_contribution_amount),
                    'target' => $project->target_amount === null ? null : $this->decimal($project->target_amount),
                    'settlement_status' => $project->settlement?->status,
                ])->all(),
                // Active first, then waiting for the money, then those who left; biggest amount first.
                'members' => $record->members
                    ->sortBy(fn (InvestorGroupMember $member): array => [
                        [InvestorGroupMember::STATUS_ACTIVE => 0, InvestorGroupMember::STATUS_PENDING => 1][$member->status] ?? 2,
                        -(float) $member->amount,
                    ])
                    ->values()
                    ->map(fn (InvestorGroupMember $member): array => [
                        'id' => (int) $member->getKey(),
                        'investor_id' => (int) $member->investor_id,
                        'name' => (string) $member->investor?->name,
                        'phone' => $member->investor?->phone,
                        'kyc_status' => (string) $member->investor?->kyc_status,
                        'amount' => $this->decimal($member->amount),
                        'status' => (string) $member->status,
                        'leaves_after_sequence' => $member->leaves_after_sequence,
                        'invested_at' => $member->invested_at?->toDateString(),
                    ])->all(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    protected function groupRow(InvestorGroup $group): array
    {
        $projects = $group->projects->sortBy('sequence_in_group')->values();
        $current = $projects->filter(fn (InvestmentProject $project): bool => in_array($project->status, ['open', 'running'], true))->last();

        return [
            'id' => (int) $group->getKey(),
            'code' => (string) $group->group_code,
            'name' => (string) $group->name,
            'status' => (string) $group->status,
            'cycle_months' => (int) $group->cycle_months,
            'auto_cycle' => (bool) $group->auto_cycle,
            'running_since' => $group->running_since?->toDateString(),
            'active_members' => (int) ($group->active_members_count ?? 0),
            'pending_members' => (int) ($group->pending_members_count ?? 0),
            'active_deposits' => $this->decimal($group->active_deposits_sum ?? 0),
            'projects_count' => (int) ($group->projects_count ?? $projects->count()),
            'investor_share_percent' => (float) $group->investor_share_percent,
            'channel_partner_share_percent' => (float) $group->channel_partner_share_percent,
            'company_share_percent' => (float) $group->company_share_percent,
            'current_project' => $current ? $this->projectMoney($current) : null,
            // Each bar carries its money too (CEO-029): the Overview card of a tapped bar showed ৳0.
            'timeline' => $projects->slice(-self::TIMELINE_PROJECTS)->values()->map(fn (InvestmentProject $project): array => $this->projectMoney($project))->all(),
        ];
    }

    /**
     * A project with its money, as the app's Overview card shows it. Uses the eager-loaded
     * `invested_sum` when the list query loaded it, else the model's own sum.
     *
     * @return array<string, mixed>
     */
    protected function projectMoney(InvestmentProject $project): array
    {
        $invested = $project->getAttribute('invested_sum');

        return [
            ...$this->timelineProject($project),
            'code' => (string) $project->project_code,
            'invested' => $this->decimal($invested === null && ! array_key_exists('invested_sum', $project->getAttributes()) ? $project->totalInvested() : (float) $invested),
            'company_contribution' => $this->decimal($project->company_contribution_amount),
            'target' => $project->target_amount === null ? null : $this->decimal($project->target_amount),
        ];
    }

    /** @return array<string, mixed> */
    protected function timelineProject(InvestmentProject $project): array
    {
        return [
            'id' => (int) $project->getKey(),
            'sequence' => $project->sequence_in_group === null ? null : (int) $project->sequence_in_group,
            'status' => (string) $project->status,
            'start_date' => $project->start_date?->toDateString(),
            'end_date' => $project->end_date?->toDateString(),
        ];
    }
}
