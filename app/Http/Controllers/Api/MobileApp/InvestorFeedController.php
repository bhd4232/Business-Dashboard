<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Feed\FeedService;
use App\Ims\Files\ImsFiles;
use App\Models\Company;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedPostImage;
use App\Models\FeedPostLike;
use App\Models\InvestorPortalAccount;
use App\Services\CompanySettingsService;
use App\Services\InvestorPortfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Investor Portal phase 2 on the phone (docs/mobile-app/ARCHITECTURE.md §3.3):
 * I8 Feed (App\Filament\Ims\Portal\Pages\Feed, portalRole "holder" — both
 * investors and channel partners). Same FeedService and rules as the web page:
 * opening marks posts seen, other investors' comments show without a name, and
 * every company is read/written inside its own company context.
 */
class InvestorFeedController extends Controller
{
    public function __construct(protected InvestorPortfolio $portfolio) {}

    /** Published feed posts across every company where the web Feed page opens (pinned first, newest first, up to 30). */
    public function index(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $settings = app(CompanySettingsService::class);
        $entries = $this->feedEntries($current);
        $posts = collect();

        foreach ($entries as $entry) {
            $company = $entry['company'];
            $name = $settings->name($company);

            $this->portfolio->inCompany($current, (int) $company->getKey(), function (InvestorPortalAccount $account) use ($company, $name, &$posts): void {
                $records = FeedPost::query()->published()
                    ->with(['images', 'comments' => fn ($query) => $query->shown()->oldest()])
                    ->withCount('likes')
                    ->orderByDesc('is_pinned')
                    ->latest('published_at')
                    ->limit(30)
                    ->get();

                $likedIds = FeedPostLike::query()
                    ->where('investor_portal_account_id', $account->getKey())
                    ->whereIn('post_id', $records->pluck('id'))
                    ->pluck('post_id')
                    ->flip();

                // Opening the feed marks its posts seen (as the web page does), in one batch.
                app(FeedService::class)->seenMany($records, $account);

                foreach ($records as $post) {
                    $posts->push([
                        'company_id' => (int) $company->getKey(),
                        'company' => $name,
                        'id' => (int) $post->getKey(),
                        'kind' => (string) $post->kind,
                        'title' => $post->title,
                        'body' => (string) $post->body,
                        'link_url' => $post->link_url,
                        'is_pinned' => (bool) $post->is_pinned,
                        'published_at' => $post->published_at?->toIso8601String(),
                        'likes_count' => (int) $post->likes_count,
                        'liked_by_me' => $likedIds->has($post->getKey()),
                        'comments_enabled' => (bool) $post->comments_enabled,
                        'images' => $post->images->map(fn (FeedPostImage $image): string => route(
                            'api.mobile.investor.feed.image',
                            ['company' => $company->getKey(), 'image' => $image->getKey()],
                            false,
                        ))->values()->all(),
                        'comments' => $post->comments->map(fn (FeedComment $comment): array => $this->commentRow($comment, $account))->values()->all(),
                    ]);
                }
            });
        }

        $items = $posts
            ->sort(fn (array $a, array $b): int => [$b['is_pinned'], (string) $b['published_at'], $b['id']] <=> [$a['is_pinned'], (string) $a['published_at'], $a['id']])
            ->take(30)
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'ims_live' => $entries->isNotEmpty(),
            'items' => $items,
        ]);
    }

    /** Likes or un-likes a published post using FeedService::toggleLike(). */
    public function toggleLike(Request $request, int $company, int $post): JsonResponse
    {
        $this->abortUnlessFeedCompany($request, $company);

        try {
            $result = $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($post): array {
                $record = FeedPost::query()->published()->find($post);
                abort_if($record === null, 404);

                $liked = app(FeedService::class)->toggleLike($record, $account);

                return [
                    'liked' => $liked,
                    'likes_count' => $record->likes()->count(),
                ];
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true, ...$result]);
    }

    /** Adds a comment to a published post using FeedService::comment(). */
    public function comment(Request $request, int $company, int $post): JsonResponse
    {
        $this->abortUnlessFeedCompany($request, $company);

        try {
            $row = $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($request, $post): array {
                $record = FeedPost::query()->published()->find($post);
                abort_if($record === null, 404);

                $comment = app(FeedService::class)->comment($record, $account, (string) $request->input('body', ''));

                return $this->commentRow($comment, $account);
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true, 'comment' => $row]);
    }

    /** Deletes the person's own comment using FeedService::deleteOwn(). */
    public function deleteComment(Request $request, int $company, int $comment): JsonResponse
    {
        $this->abortUnlessFeedCompany($request, $company);

        try {
            $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($comment): void {
                $record = FeedComment::query()->find($comment);
                abort_if($record === null, 404);

                app(FeedService::class)->deleteOwn($record, $account);
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true]);
    }

    /** Streams a published feed post picture belonging to the person's company. */
    public function image(Request $request, int $company, int $image): StreamedResponse
    {
        $this->abortUnlessFeedCompany($request, $company);

        return $this->portfolio->inCompany($this->account($request), $company, function () use ($company, $image): StreamedResponse {
            $record = FeedPostImage::query()->with('post')->find($image);
            abort_if($record === null || $record->post === null || $record->post->published_at === null || $record->post->published_at->isFuture(), 404);

            return app(ImsFiles::class)->response(Company::query()->findOrFail($company), $record->path, 'image-'.$record->getKey());
        });
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * Companies where the web Feed page opens: an investor or channel partner
     * (portalRole = holder) in a company where IMS is live.
     *
     * @return Collection<int, array{company: Company, account: InvestorPortalAccount}>
     */
    protected function feedEntries(InvestorPortalAccount $current): Collection
    {
        return $this->portfolio->entries($current)
            ->filter(fn (array $entry): bool => ($entry['account']->isInvestor() || $entry['account']->isChannelPartner()) && $entry['company']->imsIsLive())
            ->values();
    }

    protected function abortUnlessFeedCompany(Request $request, int $companyId): void
    {
        abort_unless($this->feedEntries($this->account($request))->contains(fn (array $entry): bool => (int) $entry['company']->getKey() === $companyId), 404);
    }

    /** @return array{id: int, author: string, body: string, mine: bool, created_at: ?string} */
    protected function commentRow(FeedComment $comment, InvestorPortalAccount $account): array
    {
        $mine = (int) $comment->investor_portal_account_id === (int) $account->getKey();

        return [
            'id' => (int) $comment->getKey(),
            'author' => $mine ? __('You') : __('An investor'),
            'body' => (string) $comment->body,
            'mine' => $mine,
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }

    protected function account(Request $request): InvestorPortalAccount
    {
        return $request->attributes->get('mobile_app_account');
    }

    protected function refused(ValidationException $exception): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => (string) collect($exception->errors())->flatten()->first()], 422);
    }
}
