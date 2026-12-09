<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Ims\Profit\ProposalService;
use App\Ims\Support\SupportService;
use App\Models\Company;
use App\Models\ProfitProposal;
use App\Models\ProjectSettlement;
use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O10, O16): profit
 * proposals and support messages. The rules are the web's own
 * (ProfitProposalResource, SupportThreadResource, ViewSupportThread) and the
 * same services do the work (ProposalService, SupportService). Accepting a
 * proposal only makes a draft settlement, as on the web; the settlement itself
 * is reviewed and confirmed on the website.
 */
class OfficeProposalSupportController extends OfficeRecordsController
{
    /** The loss choices the web's accept form offers. */
    public const LOSS_OUTCOMES = ['loss_investor_borne', 'loss_manager_borne'];

    // ---- O10 Profit proposals -----------------------------------------

    public function proposals(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->mayOpenProposals($user)) {
            return $this->forbidden();
        }

        // The web list opens on the pending ones, newest first.
        $items = $this->eachCompany($request, null, fn (Company $company): array => ProfitProposal::query()
            ->with('project')
            ->where('status', ProfitProposal::STATUS_PENDING)
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (ProfitProposal $proposal): array => [...$this->companyKeys($company), ...$this->proposalRow($proposal, $user)])
            ->all());

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['made_at'], (string) $a['made_at']));

        return response()->json(['ok' => true, 'items' => $items, 'outcomes' => $this->lossOutcomes()]);
    }

    public function proposalAccept(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.proposals.approve', function () use ($request, $id): JsonResponse {
            $proposal = ProfitProposal::query()->findOrFail($id);
            $options = [];

            // A loss needs the two answers the web's form asks for.
            if ((float) ($proposal->figures['net_profit'] ?? 0) < 0) {
                $outcome = (string) $request->input('outcome', '');
                $reason = trim((string) $request->input('loss_reason', ''));

                if (! in_array($outcome, self::LOSS_OUTCOMES, true)) {
                    return $this->refusedWith(__('Choose who bears the loss.'));
                }

                if ($reason === '') {
                    return $this->refusedWith(__('Write why the loss happened.'));
                }

                $options = ['outcome' => $outcome, 'loss_reason' => $reason];
            }

            return $this->decide(fn () => app(ProposalService::class)->accept($proposal, $this->user($request), $options), __('Draft settlement made. Review and confirm it.'));
        });
    }

    public function proposalByHand(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.proposals.approve', function () use ($request, $id): JsonResponse {
            $proposal = ProfitProposal::query()->findOrFail($id);
            $value = $request->input('net_profit');

            if (! is_numeric($value) || (float) $value < 0) {
                return $this->refusedWith(__('Enter the net profit as a number of 0 or more.'));
            }

            return $this->decide(fn () => app(ProposalService::class)->enterByHand($proposal, $this->user($request), (float) $value), __('Draft settlement made. Review and confirm it.'));
        });
    }

    public function proposalDismiss(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.proposals.approve', function () use ($request, $id): JsonResponse {
            $proposal = ProfitProposal::query()->findOrFail($id);

            // The service checks the reason (at least 5 letters) and the decided state.
            return $this->decide(fn () => app(ProposalService::class)->dismiss($proposal, $this->user($request), trim((string) $request->input('reason', ''))), __('Proposal dismissed'));
        });
    }

    // ---- O16 Support messages -----------------------------------------

    public function support(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->mayOpenSupport($user)) {
            return $this->forbidden();
        }

        // The web list opens on the open ones: unread first, then the latest message.
        $items = $this->eachCompany($request, null, fn (Company $company): array => SupportThread::query()
            ->with(['investor', 'project'])
            ->where('status', SupportThread::STATUS_OPEN)
            ->orderByDesc('staff_unread')
            ->latest('last_message_at')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (SupportThread $thread): array => [...$this->companyKeys($company), ...$this->threadRow($thread)])
            ->all());

        usort($items, fn (array $a, array $b): int => [$b['unread'], (string) $b['last_message_at']] <=> [$a['unread'], (string) $a['last_message_at']]);

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function supportShow(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inSupportCompany($request, $company, function (Company $company) use ($request, $id): JsonResponse {
            $thread = SupportThread::query()->with(['investor', 'project'])->findOrFail($id);
            // Opening the conversation marks it read, as the web page does.
            app(SupportService::class)->markReadByStaff($thread);
            $mayReply = $this->user($request)->hasPermission('ims.support.reply');

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                ...$this->threadRow($thread->refresh()),
                'can_reply' => $mayReply,
                'can_close' => $mayReply && $thread->isOpen(),
                'messages' => $thread->messages()->with('user')->get()->map(fn (SupportMessage $message): array => [
                    'id' => (int) $message->getKey(),
                    'from_staff' => (bool) $message->from_staff,
                    'by' => $message->from_staff ? ($message->user?->name ?? __('Office')) : __('Investor'),
                    'body' => (string) $message->body,
                    'sent_at' => $message->created_at?->toIso8601String(),
                ])->all(),
            ]);
        });
    }

    public function supportReply(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.support.reply', function () use ($request, $id): JsonResponse {
            $thread = SupportThread::query()->findOrFail($id);

            // The service checks the message (1–3000 letters).
            return $this->decide(fn () => app(SupportService::class)->staffReply($thread, $this->user($request), (string) $request->input('body', ''), $request->boolean('close')), __('Answer sent'));
        });
    }

    public function supportClose(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.support.reply', function () use ($request, $id): JsonResponse {
            $thread = SupportThread::query()->findOrFail($id);

            // The web shows "Close" only while the conversation is open.
            if (! $thread->isOpen()) {
                return $this->refusedWith(__('This conversation is already closed.'));
            }

            return $this->decide(fn () => app(SupportService::class)->close($thread, $this->user($request)), __('Conversation closed'));
        });
    }

    // ---- Helpers -------------------------------------------------------

    /** The web page's own rule (ProfitProposalResource::canAccess). */
    protected function mayOpenProposals(User $user): bool
    {
        return $user->hasPermission('ims.proposals.approve') || $user->hasPermission('investments.view');
    }

    /** The web page's own rule (SupportThreadResource::canAccess). */
    protected function mayOpenSupport(User $user): bool
    {
        return $user->hasPermission('ims.support.reply') || $user->hasPermission('investments.view');
    }

    /** @param  callable(Company): JsonResponse  $callback */
    protected function inSupportCompany(Request $request, int $companyId, callable $callback): JsonResponse
    {
        $user = $this->user($request);
        $company = $this->companies->for($user)->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        abort_if($company === null, 404);

        if (! $this->mayOpenSupport($user)) {
            return $this->forbidden();
        }

        return $this->context->within($company, fn (): JsonResponse => $callback($company));
    }

    /** Runs a service decision; its refusals come back as the ERP's own words. */
    protected function decide(callable $work, string $message): JsonResponse
    {
        try {
            $work();
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        } catch (RuntimeException $exception) {
            // The settlement service refuses with a plain exception (for example a project that is not closed).
            return $this->refusedWith(__($exception->getMessage()));
        }

        return response()->json(['ok' => true, 'message' => $message]);
    }

    protected function refusedWith(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    /** @return list<array{key: string, label: string}> */
    protected function lossOutcomes(): array
    {
        return collect(self::LOSS_OUTCOMES)->map(fn (string $key): array => ['key' => $key, 'label' => __(ProjectSettlement::OUTCOMES[$key])])->all();
    }

    /** @return array<string, mixed> */
    protected function proposalRow(ProfitProposal $proposal, User $user): array
    {
        $figures = $proposal->figures ?? [];
        $net = (float) ($figures['net_profit'] ?? 0);

        return [
            'id' => (int) $proposal->getKey(),
            'project' => (string) $proposal->project?->name,
            'period_start' => $proposal->period_start?->toDateString(),
            'period_end' => $proposal->period_end?->toDateString(),
            'revenue' => $this->decimal($figures['revenue'] ?? 0),
            'costs' => $this->decimal($figures['costs']['total'] ?? 0),
            'net_profit' => $this->decimal($net),
            'is_loss' => $net < 0,
            'shared_products' => (int) ($figures['shared_products'] ?? 0),
            'status' => (string) $proposal->status,
            'status_label' => ProfitProposal::statusLabel($proposal->status),
            'made_at' => $proposal->created_at?->toIso8601String(),
            'can_decide' => $proposal->status === ProfitProposal::STATUS_PENDING && $user->hasPermission('ims.proposals.approve'),
        ];
    }

    /** @return array<string, mixed> */
    protected function threadRow(SupportThread $thread): array
    {
        return [
            'id' => (int) $thread->getKey(),
            'subject' => (string) $thread->subject,
            'investor' => (string) $thread->investor?->name,
            'phone' => $thread->investor?->phone,
            'project' => $thread->project?->name,
            'status' => (string) $thread->status,
            'unread' => (bool) $thread->staff_unread,
            'last_message_at' => $thread->last_message_at?->toIso8601String(),
        ];
    }
}
