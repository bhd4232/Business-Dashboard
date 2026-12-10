<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Transparency\InvestorProjectSummary;
use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\InvestorPortalAccount;
use App\Services\AuditLogService;
use App\Services\CompanyStorageService;
use App\Services\InvestorPortalService;
use App\Services\InvestorPortfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The investor side of the IMS Android app (docs/mobile-app/ARCHITECTURE.md
 * §3.3). Everything comes from InvestorPortfolio, the reader behind the web
 * portal: the person's own money only, from every business they invest in,
 * added up per currency. Money is sent as decimal strings.
 */
class InvestorController extends Controller
{
    public function __construct(protected InvestorPortfolio $portfolio) {}

    /** I1 Investor home. */
    public function home(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $summary = $this->portfolio->summary($account);
        $currency = array_key_exists('BDT', $summary) ? 'BDT' : (array_key_first($summary) ?? 'BDT');
        $main = $summary[$currency] ?? [];

        $projects = $this->portfolio->projects($account);
        $live = array_values(array_filter($projects, fn (array $row): bool => in_array($row['project']->status, ['open', 'running'], true)));
        $running = count($live);

        // When the next profit can come (INV-005/011): profit is worked out when a project's cycle ends,
        // so the soonest end date among the person's open and running projects.
        $today = now()->toDateString();
        $ending = collect($live)->filter(fn (array $row): bool => $row['project']->end_date !== null)
            ->sortBy(fn (array $row): string => ($row['project']->end_date->toDateString() < $today ? '1' : '0').$row['project']->end_date->toDateString())
            ->first();

        return response()->json([
            'ok' => true,
            'name' => (string) $account->name,
            'currency' => $currency,
            'capital_at_work' => $this->money($main['capital_at_work'] ?? 0),
            'total_invested' => $this->money($main['total_invested'] ?? 0),
            'profit_received' => $this->money($main['profit_received'] ?? 0),
            'profit_pending' => $this->money($main['profit_pending'] ?? 0),
            'paid_out' => $this->money($main['paid_out'] ?? 0),
            'active' => $account->isActive(),
            'active_projects' => $running,
            'projects' => count($projects),
            'other_currencies' => array_values(array_diff(array_keys($summary), [$currency])),
            'next_settlement' => $ending === null ? null : [
                'project' => trim($ending['project']->project_code.' — '.$ending['project']->name, ' —'),
                'end_date' => $ending['project']->end_date->toDateString(),
            ],
        ]);
    }

    /** I2 My projects. */
    public function projects(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $rows = $this->portfolio->projects($account);

        // Profit per project (paid and still to pay), so each project card can show the person's own money (INV-008).
        $profit = [];
        foreach ($this->portfolio->payouts($account) as $payout) {
            if ($payout['project_key'] !== null) {
                $profit[$payout['project_key']] = ($profit[$payout['project_key']] ?? 0) + (float) $payout['profit_share_amount'];
            }
        }

        return response()->json([
            'ok' => true,
            'items' => array_map(fn (array $row): array => [
                'key' => $row['company']->getKey().':'.$row['project']->getKey(),
                'my_capital' => $this->money($row['my_capital'] ?? 0),
                'my_profit' => $this->money($profit[$row['company']->getKey().':'.$row['project']->getKey()] ?? 0),
                'id' => (int) $row['project']->getKey(),
                'company_id' => (int) $row['company']->getKey(),
                'company' => (string) $row['company_name'],
                'code' => (string) $row['project']->project_code,
                'name' => (string) $row['project']->name,
                'status' => (string) $row['project']->status,
                'currency' => (string) $row['currency'],
                'start_date' => $row['project']->start_date?->toDateString(),
                'end_date' => $row['project']->end_date?->toDateString(),
            ], $rows),
        ]);
    }

    /**
     * I3 Project detail: only what InvestorProjectSummary lets an investor see
     * (no customer, supplier, unit price or other investor), in the company
     * the project belongs to.
     */
    public function project(Request $request, int $company, int $project): JsonResponse
    {
        return $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($project, $company): JsonResponse {
            $record = InvestmentProject::query()->find($project);
            $investor = $account->investor;
            $summary = $record && $investor ? app(InvestorProjectSummary::class)->for($record, $investor) : null;

            abort_if($summary === null, 404);

            $figures = $summary['figures'];

            return response()->json([
                'ok' => true,
                'company_id' => $company,
                'plan' => [...$summary['plan'], 'target_amount' => $summary['plan']['target_amount'] === null ? null : $this->money($summary['plan']['target_amount'])],
                'follows' => $summary['follows'],
                'updates' => array_map(fn (array $update): array => array_diff_key($update, ['photo_ids' => true]), $summary['updates']),
                'milestones' => $summary['milestones'],
                'shipments' => $summary['shipments'],
                'figures' => $figures === null ? null : [
                    'estimated' => (bool) $figures['estimated'],
                    'my_capital' => $this->money($figures['my_capital']),
                    'my_share' => $this->money($figures['my_share']),
                    'revenue' => $this->money($figures['revenue']),
                    'net_profit' => $this->money($figures['net_profit']),
                    'investor_share_percent' => (float) $figures['investor_share_percent'],
                    // For the plain "how your share was worked out" line (INV-005): the investors' part of the
                    // profit, and the person's money as a share of all the capital in the project.
                    'investor_pool' => $this->money($figures['investor_pool'] ?? 0),
                    'my_capital_percent' => round((float) $figures['my_capital'] * 100 / max(0.01, (float) ($figures['capital_base'] ?? 0)), 2),
                    'units_bought' => (int) $figures['units_bought'],
                    'units_sold' => (int) $figures['units_sold'],
                    'units_in_stock' => (int) $figures['units_in_stock'],
                ],
            ]);
        });
    }

    /** I4 Payouts (profit history), every company, newest first. */
    public function payouts(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'items' => array_map(fn (array $row): array => [
                'key' => (string) $row['key'],
                'company' => (string) $row['company_name'],
                'currency' => (string) $row['currency'],
                'project' => $row['project'],
                'project_key' => $row['project_key'],
                'investment_amount' => $this->money($row['investment_amount']),
                'profit_share_amount' => $this->money($row['profit_share_amount']),
                'principal_returned' => $this->money($row['principal_returned']),
                'total_payout' => $this->money($row['total_payout']),
                'stays_invested' => (bool) $row['stays_invested'],
                'payment_status' => (string) $row['payment_status'],
                'paid_at' => $row['paid_at']?->toDateString(),
                // As the web's Payouts page: the bank reference and the investor's choice for the next cycle.
                'payment_reference' => $row['payment_reference'] ?? null,
                'election' => $row['election'] ?? null,
            ], $this->portfolio->payouts($this->account($request))),
        ]);
    }

    /** I5 Statement: every money event, signed from the investor's side, newest first. */
    public function statement(Request $request): JsonResponse
    {
        $lines = $this->portfolio->statement($this->account($request))->take(500);

        return response()->json([
            'ok' => true,
            'items' => $lines->map(fn (array $line): array => [
                'date' => $line['date']->toDateString(),
                'type' => (string) $line['type'],
                'label' => (string) $line['label'],
                'project' => $line['project'],
                'project_key' => $line['project_key'],
                'company' => (string) $line['company_name'],
                'currency' => (string) $line['currency'],
                'amount' => $this->money($line['amount']),
            ])->values()->all(),
        ]);
    }

    /** I6 Documents (view and download). */
    public function documents(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'items' => array_map(function (array $row): array {
                [$companyId, $documentId] = array_map('intval', explode('-', (string) $row['key'], 2));

                return [
                    'company_id' => $companyId,
                    'id' => $documentId,
                    'company' => (string) $row['company_name'],
                    'label' => (string) $row['label'],
                    'about' => (string) $row['about'],
                    'created_at' => $row['created_at']?->toDateString(),
                ];
            }, $this->portfolio->documents($this->account($request))),
        ]);
    }

    /**
     * One document, only from the person's own document scope in that company
     * (the same rule as the web portal's InvestorPortalDocumentController).
     */
    public function downloadDocument(Request $request, int $company, int $document, InvestorPortalService $portal, CompanyStorageService $storage): StreamedResponse
    {
        return $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($document, $portal, $storage, $company): StreamedResponse {
            $record = $portal->documents($account)->whereKey($document)->first();

            abort_if($record === null || blank($record->file_path), 404);

            try {
                $location = $storage->locatePrivate($record->file_path, Company::query()->findOrFail($company));
            } catch (InvalidArgumentException) {
                abort(404);
            }

            abort_if($location === null, 404);

            app(AuditLogService::class)->record('investor_portal.document_downloaded', $record, [], ['via' => 'mobile_app']);

            return Storage::disk($location['disk'])->response(
                $location['path'],
                basename($location['path']),
                ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
                'attachment',
            );
        });
    }

    /** C8 Notifications: what the portal sent the person, from every company, newest first. */
    public function notifications(Request $request): JsonResponse
    {
        $rows = collect();

        foreach ($this->portfolio->entries($this->account($request)) as $entry) {
            foreach ($entry['account']->notifications()->latest()->limit(50)->get() as $notification) {
                $rows->push([
                    'id' => (string) $notification->getKey(),
                    'title' => (string) ($notification->data['title'] ?? ''),
                    'body' => (string) ($notification->data['body'] ?? ''),
                    'read' => $notification->read_at !== null,
                    'created_at' => $notification->created_at?->toIso8601String(),
                ]);
            }
        }

        return response()->json(['ok' => true, 'items' => $rows->sortByDesc('created_at')->values()->take(100)->all()]);
    }

    protected function account(Request $request): InvestorPortalAccount
    {
        return $request->attributes->get('mobile_app_account');
    }

    protected function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
