<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\ResellerTeamCommission;
use App\Services\ResellerReferralService;
use App\Services\ResellerTeamLeaderService;
use App\Services\ResellerTeamOverviewService;
use App\Services\ResellerTeamService;
use App\Support\ResellerStaffPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The portal's "Referral team" page for the StorX panel (21_RESELLER_TEAM_REFERRAL_PLAN.md §5 and §8), with the
 * same services: a leader sees their code, the way from click to member, the members and their share order by order;
 * everyone else sees how far they are from becoming a leader, and applies. Owner only. While the program is off only
 * somebody who already leads a team sees it. A leader never sees a member's phone, customers, profit or balance.
 */
class ReferralTeamController extends ResellerApiController
{
    protected const PAGE = 20;

    public function show(Request $request, ResellerTeamLeaderService $leaders, ResellerTeamOverviewService $overview): JsonResponse
    {
        $reseller = $this->reseller($request);

        if (! $reseller->hasLeaderRate() && ! ResellerTeamService::enabledFor($reseller)) {
            return $this->fail('team_off', 404);
        }

        $stage = $leaders->stage($reseller);
        $delivered = $leaders->delivered($reseller);
        $required = $leaders->required($reseller);
        $application = $leaders->latest($reseller);
        $leads = $reseller->hasLeaderRate();
        $leader = $reseller->referrer;
        $data = [
            'stage' => $stage,
            'member_of' => $leader ? ResellerReferralService::storeName($leader) : null,
            'progress' => ['delivered' => $delivered, 'required' => $required],
            'application' => $application ? [
                'status' => $application->status,
                // The store's reason is written for the reseller, and the portal's page shows it too.
                'reason' => $application->reason,
                'date' => $application->created_at?->toIso8601String(),
            ] : null,
            'block_reason' => $stage === ResellerTeamLeaderService::STAGE_BLOCKED ? $reseller->team_leader_block_reason : null,
            'reapply_from' => $leaders->reapplyFrom($reseller)?->toIso8601String(),
            'rules' => $stage === ResellerTeamLeaderService::STAGE_READY ? $leaders->rules(ResellerTeamService::setting($reseller)) : null,
        ];

        if ($leads) {
            $page = max(1, (int) $request->query('page', 1));
            $shares = ResellerTeamCommission::query()
                ->where('leader_id', $reseller->getKey())
                ->with(['order:id,order_number', 'member:id,name'])
                ->latest()->latest('id')
                ->paginate(self::PAGE, page: $page);

            $data += [
                // The code a new reseller types (or finds in the link) when applying; only while the program is on.
                'code' => $reseller->isTeamLeader() && ResellerTeamService::enabledFor($reseller) ? $reseller->referral_code : null,
                'figures' => $overview->figures($reseller),
                'funnel' => $overview->funnel($reseller),
                'members' => $overview->memberRows($reseller, 100)->map(fn (array $row): array => [
                    'name' => $row['name'], 'store' => $row['store'], 'status' => $row['status'],
                    'joined_at' => $row['joined_at']?->toIso8601String(),
                    'orders' => $row['orders'], 'purchases' => $row['purchases'], 'share' => $row['share'],
                ])->all(),
                'shares' => [
                    'data' => $shares->getCollection()->map(fn (ResellerTeamCommission $row): array => [
                        'order' => $row->order?->order_number,
                        'member' => $row->member?->name,
                        'date' => $row->created_at?->toIso8601String(),
                        'purchase' => round((float) $row->company_amount + (float) $row->amount, 2),
                        'share' => round((float) $row->amount, 2),
                        'state' => $row->state(),
                        'state_label' => $row->stateLabel(),
                    ])->all(),
                    'page' => $shares->currentPage(),
                    'pages' => $shares->lastPage(),
                ],
            ];
        }

        return response()->json(['data' => $data]);
    }

    /** Asks to become a leader, accepting the rules of `version` (the ones on the screen). */
    public function apply(Request $request, ResellerTeamLeaderService $leaders): JsonResponse
    {
        $data = $request->validate(['accepted' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:1']]);
        $reseller = $this->reseller($request);

        if (! ResellerTeamService::enabledFor($reseller)) {
            return $this->fail('team_off', 404);
        }

        // Accepting the rules is the reseller's own act, as on the portal: staff signed in as them cannot do it.
        if (ResellerStaffPreview::fromApi() !== null) {
            return $this->fail('reseller_only', 403);
        }

        $leaders->apply($reseller, (bool) $data['accepted'], (int) $data['version'], $request);

        return response()->json(['data' => ['stage' => $leaders->stage($reseller->fresh())]], 201);
    }
}
