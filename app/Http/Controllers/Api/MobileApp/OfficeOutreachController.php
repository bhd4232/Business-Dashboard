<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Ims\Feed\FeedService;
use App\Ims\Office\AllCompaniesFigures;
use App\Ims\Onboarding\InviteService;
use App\Ims\Settings\ImsSettings;
use App\Ims\Transparency\ProjectUpdateService;
use App\Models\Company;
use App\Ims\Files\ImsFiles;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedPostImage;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorInvite;
use App\Models\Investment;
use App\Models\ProjectUpdate;
use App\Models\ProjectUpdatePhoto;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Investment\InvestorPlacementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O17, O18, O19): news
 * for investors (project updates and feed posts, with photos from the phone),
 * investor invites to share by WhatsApp or SMS, and the "All companies" page.
 * The rules are the web's own (ProjectUpdateResource, FeedPostResource,
 * InvestorInviteResource, AllCompanies page) and the same services do the
 * work (ProjectUpdateService, FeedService, InviteService, AllCompaniesFigures).
 * A post opens with its comments and their writers, and a comment can be
 * hidden (owner 2026-12-17). A project update opens whole and can be deleted
 * (to Trash) from the app (owner 2026-12-17). Pinning, closing comments and
 * deleting a post stay on the web.
 */
class OfficeOutreachController extends OfficeRecordsController
{
    // ---- O17 Project updates -------------------------------------------

    public function updates(Request $request): JsonResponse
    {
        $projects = [];
        $user = $this->user($request);

        $items = $this->eachCompany($request, 'ims.updates.manage', function (Company $company) use (&$projects, $user): array {
            // Who is told about an update: the project's investors (ProjectUpdateService::tellInvestors).
            $audience = Investment::query()->selectRaw('project_id, COUNT(DISTINCT investor_id) as people')
                ->groupBy('project_id')->pluck('people', 'project_id');

            // The web form's project list: every project not settled yet, with its group (owner 2026-12-17).
            foreach (InvestmentProject::query()->with('group:id,group_code,name')->where('status', '!=', 'settled')->orderByDesc('id')->get() as $project) {
                $projects[] = [
                    'company_id' => (int) $company->getKey(),
                    'company' => (string) $company->name,
                    'id' => (int) $project->getKey(),
                    'name' => (string) $project->name,
                    'code' => (string) $project->project_code,
                    'group' => $project->group ? trim($project->group->group_code.' — '.$project->group->name, ' —') : null,
                    'investors' => (int) ($audience[$project->getKey()] ?? 0),
                ];
            }

            return ProjectUpdate::query()->with(['project.group:id,group_code,name', 'photos'])->latest('id')->limit(self::LIST_LIMIT)->get()
                ->map(fn (ProjectUpdate $update): array => [
                    ...$this->updateRow($company, $update, $user),
                    'investors' => (int) ($audience[$update->project_id] ?? 0),
                ])->all();
        });

        if ($items === null) {
            return $this->forbidden();
        }

        usort($items, fn (array $a, array $b): int => [(string) $b['written_at'], $b['id']] <=> [(string) $a['written_at'], $a['id']]);

        return response()->json(['ok' => true, 'items' => $items, 'projects' => $projects, 'max_photos' => ProjectUpdate::MAX_PHOTOS]);
    }

    /** One update, whole: every photo, the text, who wrote it (owner 2026-12-17: "view it"). */
    public function updateOne(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.updates.manage', function (Company $company) use ($request, $id): JsonResponse {
            $update = ProjectUpdate::query()->with(['project.group:id,group_code,name', 'photos'])->findOrFail($id);

            return response()->json([
                'ok' => true,
                ...$this->updateRow($company, $update, $this->user($request), photoLimit: null),
                'investors' => (int) Investment::query()->where('project_id', $update->project_id)->distinct()->count('investor_id'),
                'written_by' => $update->created_by ? (string) User::query()->whereKey($update->created_by)->value('name') : null,
            ]);
        });
    }

    /** An update's photo for the app (the same private file the web shows). */
    public function updatePhoto(Request $request, int $company, int $photo): JsonResponse|StreamedResponse
    {
        return $this->inCompanyFile($request, $company, 'ims.updates.manage', function (Company $company) use ($photo): StreamedResponse {
            $record = ProjectUpdatePhoto::query()->whereHas('projectUpdate')->findOrFail($photo);

            return app(ImsFiles::class)->response($company, $record->path, 'photo-'.$record->getKey());
        });
    }

    /** The web's "Write an update" form: project, title, text, video link, up to twelve photos, "Show to investors now". */
    public function updateCreate(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.updates.manage', function () use ($request): JsonResponse {
            $project = InvestmentProject::query()->where('status', '!=', 'settled')->find((int) $request->input('project_id'));
            $title = trim((string) $request->input('title', ''));
            $video = trim((string) $request->input('video_url', ''));

            if ($project === null) {
                return $this->refusedWith(__('Choose the project.'));
            }

            if ($title === '' || mb_strlen($title) > 255) {
                return $this->refusedWith(__('Write a title (up to 255 letters).'));
            }

            if ($video !== '' && (mb_strlen($video) > 500 || ! filter_var($video, FILTER_VALIDATE_URL))) {
                return $this->refusedWith(__('The video link is not a web address.'));
            }

            $photos = $this->images($request, 'photos');

            if ($photos === null) {
                return $this->refusedWith(__('A photo could not be read. Try again.'));
            }

            $data = [
                'project_id' => (int) $project->getKey(),
                'title' => $title,
                'body' => trim((string) $request->input('body', '')) ?: null,
                'video_url' => $video === '' ? null : $video,
                'visible_to_investors' => $request->boolean('visible'),
            ];

            // Say how many investors were told, so the office knows the news went out (owner 2026-12-17).
            $told = (int) Investment::query()->where('project_id', $project->getKey())->distinct()->count('investor_id');
            $message = $data['visible_to_investors'] && $told > 0
                ? __('Update posted. :count investors were told.', ['count' => $told])
                : __('Update saved');

            // The service checks the permission, the number of photos and each photo's type and size.
            return $this->decide(fn () => app(ProjectUpdateService::class)->create($data, $photos, $this->user($request)), $message);
        });
    }

    public function updateShow(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.updates.manage', function () use ($request, $id): JsonResponse {
            $update = ProjectUpdate::query()->findOrFail($id);

            return $this->decide(fn () => app(ProjectUpdateService::class)->show($update, $this->user($request)), __('Investors can see it now'));
        });
    }

    /**
     * Deletes an update (owner 2026-12-17): it goes to Trash first and investors no longer see it.
     * The title is typed to confirm (TypeToConfirmDelete); the Gate decides who may delete
     * (`ims.updates.manage`). Restore and delete-for-good are on the web's Trash page.
     */
    public function updateTrash(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.updates.manage', function () use ($request, $id): JsonResponse {
            $update = ProjectUpdate::query()->findOrFail($id);

            if (! $this->user($request)->can('delete', $update)) {
                return $this->forbidden();
            }

            if (trim((string) $request->input('title')) !== trim((string) $update->title)) {
                return $this->refusedWith(__('Type the title exactly as shown to delete it.'));
            }

            app(AuditLogService::class)->record('ims.project_update_trashed_from_app', $update, null, ['title' => $update->title, 'project_id' => $update->project_id]);
            $update->delete();

            return response()->json(['ok' => true, 'message' => __('Moved to Trash')]);
        });
    }

    /** @return array<string, mixed> */
    protected function updateRow(Company $company, ProjectUpdate $update, User $user, ?int $photoLimit = 4): array
    {
        $project = $update->project;
        $photos = $photoLimit === null ? $update->photos : $update->photos->take($photoLimit);

        return [
            ...$this->companyKeys($company),
            'id' => (int) $update->getKey(),
            'project_id' => (int) $update->project_id,
            'project' => (string) $project?->name,
            'group' => $project?->group ? trim($project->group->group_code.' — '.$project->group->name, ' —') : null,
            'title' => (string) $update->title,
            'body' => $update->body,
            'video_url' => $update->video_url,
            'visible' => (bool) $update->visible_to_investors,
            'photos' => $update->photos->count(),
            'photo_urls' => $photos->map(fn (ProjectUpdatePhoto $photo): string => route(
                'api.mobile.office.update.photo',
                ['company' => $company->getKey(), 'photo' => $photo->getKey()],
                false,
            ))->values()->all(),
            'written_on' => $update->created_at?->toDateString(),
            'written_at' => $update->created_at?->toIso8601String(),
            'can_delete' => $user->can('delete', $update),
        ];
    }

    // ---- O17 Feed posts ------------------------------------------------

    public function feed(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('ims.feed.write') && ! $user->hasPermission('ims.feed.moderate')) {
            return $this->forbidden();
        }

        $items = $this->eachCompany($request, null, fn (Company $company): array => FeedPost::query()
            ->withCount(['views', 'likes', 'comments'])->latest('published_at')->limit(self::LIST_LIMIT)->get()
            ->map(fn (FeedPost $post): array => [
                ...$this->companyKeys($company),
                'id' => (int) $post->getKey(),
                'kind' => (string) $post->kind,
                'title' => $post->title,
                'body' => (string) $post->body,
                'pinned' => (bool) $post->is_pinned,
                'seen' => (int) $post->views_count,
                'likes' => (int) $post->likes_count,
                'comments' => (int) $post->comments_count,
                'posted_on' => $post->published_at?->toDateString(),
            ])->all());

        usort($items, fn (array $a, array $b): int => [(string) $b['posted_on'], $b['id']] <=> [(string) $a['posted_on'], $a['id']]);

        // The companies a post can go to, with their logos, for the app's "Post as" switch (owner 2026-12-15).
        // An investor reads only the feed of a company where they hold an account
        // (InvestorFeedController::feedEntries), so each company says how many investors will see
        // the post, and the one with the most investors comes first: the app picks it by default.
        // Before this (owner 2026-12-16) the list was by name and a post could go where nobody reads it.
        $companies = $this->companies->for($user)
            ->map(fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => (string) $company->name,
                'logo_url' => OfficeWebsiteController::logoUrl($company),
                'investors' => $this->feedAudience($company),
            ])
            ->sortBy([['investors', 'desc'], ['id', 'asc']])
            ->values()->all();

        return response()->json([
            'ok' => true,
            'can_write' => $user->hasPermission('ims.feed.write'),
            'companies' => $companies,
            'items' => $items,
            'kinds' => collect(FeedPost::KINDS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label)])->values()->all(),
            'max_images' => FeedPost::MAX_IMAGES,
        ]);
    }

    /** The web's "Write a post" form: kind, title, text, link, up to six pictures, pin, comments open. */
    public function feedCreate(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.feed.write', function (Company $company) use ($request): JsonResponse {
            $body = trim((string) $request->input('body', ''));
            $title = trim((string) $request->input('title', ''));
            $link = trim((string) $request->input('link_url', ''));
            $kind = (string) $request->input('kind', 'post');

            if (! array_key_exists($kind, FeedPost::KINDS)) {
                return $this->refusedWith(__('Choose the kind of post.'));
            }

            if ($body === '') {
                return $this->refusedWith(__('Write the text of the post.'));
            }

            if (mb_strlen($title) > 255) {
                return $this->refusedWith(__('Write a title (up to 255 letters).'));
            }

            if ($link !== '' && (mb_strlen($link) > 500 || ! filter_var($link, FILTER_VALIDATE_URL))) {
                return $this->refusedWith(__('The link is not a web address.'));
            }

            $images = $this->images($request, 'images');

            if ($images === null) {
                return $this->refusedWith(__('A photo could not be read. Try again.'));
            }

            $data = [
                'kind' => $kind,
                'title' => $title === '' ? null : $title,
                'body' => $body,
                'link_url' => $link === '' ? null : $link,
                'is_pinned' => $request->boolean('pinned'),
                'comments_enabled' => $request->boolean('comments', true),
            ];

            return $this->decide(fn () => app(FeedService::class)->post($company, $data, $images, $this->user($request)), __('Posted'));
        });
    }

    /**
     * One post opened from the app's Feed (owner 2026-12-17): the whole text, the pictures, the
     * counts and every comment with its writer's name, as the web's post page and its Comments
     * list show them to the office (investors see each other's comments without a name).
     */
    public function feedPost(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, $this->feedPermission($request), function (Company $company) use ($request, $id): JsonResponse {
            $post = FeedPost::query()
                ->with(['images', 'comments' => fn ($query) => $query->with('account')->oldest('id')])
                ->withCount(['views', 'likes', 'comments'])
                ->findOrFail($id);

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                'id' => (int) $post->getKey(),
                'kind' => (string) $post->kind,
                'kind_label' => __(FeedPost::KINDS[$post->kind] ?? (string) $post->kind),
                'title' => $post->title,
                'body' => (string) $post->body,
                'link_url' => $post->link_url,
                'pinned' => (bool) $post->is_pinned,
                'comments_enabled' => (bool) $post->comments_enabled,
                'published_at' => $post->published_at?->toIso8601String(),
                'seen' => (int) $post->views_count,
                'likes' => (int) $post->likes_count,
                'comments_count' => (int) $post->comments_count,
                'can_hide' => $this->user($request)->hasPermission('ims.feed.moderate'),
                'images' => $post->images->map(fn (FeedPostImage $image): string => route(
                    'api.mobile.office.feed.image',
                    ['company' => $company->getKey(), 'image' => $image->getKey()],
                    false,
                ))->values()->all(),
                'comments' => $post->comments->map(fn (FeedComment $comment): array => [
                    'id' => (int) $comment->getKey(),
                    'author' => (string) ($comment->account?->name ?: __('An investor')),
                    'body' => (string) $comment->body,
                    'hidden' => $comment->hidden_at !== null,
                    'created_at' => $comment->created_at?->toIso8601String(),
                ])->values()->all(),
            ]);
        });
    }

    /** A post's picture for the app's post page (the same file the web shows). */
    public function feedImage(Request $request, int $company, int $image): JsonResponse|StreamedResponse
    {
        return $this->inCompanyFile($request, $company, $this->feedPermission($request), function (Company $company) use ($image): StreamedResponse {
            $record = FeedPostImage::query()->findOrFail($image);

            return app(ImsFiles::class)->response($company, $record->path, 'image-'.$record->getKey());
        });
    }

    /** The web's "Hide" on a comment (ims.feed.moderate); the writer and other investors no longer see it. */
    public function feedCommentHide(Request $request, int $company, int $comment): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.feed.moderate', function () use ($request, $comment): JsonResponse {
            $record = FeedComment::query()->findOrFail($comment);

            return $this->decide(fn () => app(FeedService::class)->hide($record, $this->user($request)), __('Comment hidden'));
        });
    }

    /** The Feed page opens with either feed permission; the post page and its pictures follow it. */
    private function feedPermission(Request $request): string
    {
        return $this->user($request)->hasPermission('ims.feed.write') ? 'ims.feed.write' : 'ims.feed.moderate';
    }

    /** [inCompany] for a file: a company this person may not open is a 404, a missing permission a 403. */
    private function inCompanyFile(Request $request, int $companyId, string $permission, callable $callback): JsonResponse|StreamedResponse
    {
        $user = $this->user($request);
        $company = $this->companies->for($user)->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);
        abort_if($company === null, 404);

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        return $this->context->within($company, fn () => $callback($company));
    }

    /** How many investors read this company's feed: the ones FeedService::post() notifies (an investor with a portal account). */
    private function feedAudience(Company $company): int
    {
        return (int) $this->context->within($company, fn (): int => Investor::query()->whereHas('portalAccount')->count());
    }

    // ---- O18 Investor invites ------------------------------------------

    public function invites(Request $request): JsonResponse
    {
        $companies = [];

        $items = $this->eachCompany($request, 'investments.portal_manage', function (Company $company) use (&$companies): array {
            $companies[] = [
                ...$this->companyKeys($company),
                'ims_live' => (bool) $company->imsIsLive(),
                'joining_on' => (bool) ImsSettings::get($company, 'invite_registration_enabled', false),
                // Owner 2026-12-17: every invite made in the app names the group or project the person joins.
                'places' => app(InvestorPlacementService::class)->choices(),
            ];

            return InvestorInvite::query()->with(['inviter', 'group', 'project'])->latest('id')->limit(self::LIST_LIMIT)->get()
                ->map(fn (InvestorInvite $invite): array => [...$this->companyKeys($company), ...$this->inviteRow($invite)])
                ->all();
        });

        if ($items === null) {
            return $this->forbidden();
        }

        usort($items, fn (array $a, array $b): int => (string) $b['sent_at'] <=> (string) $a['sent_at']);

        return response()->json(['ok' => true, 'items' => $items, 'companies' => $companies, 'valid_days' => InvestorInvite::VALID_DAYS]);
    }

    /** The web's "Invite an investor": a phone or e-mail and a name; the link comes back to share by hand when it could not be sent. */
    public function inviteCreate(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.portal_manage', function (Company $company) use ($request): JsonResponse {
            $name = trim((string) $request->input('name', ''));

            if (mb_strlen($name) > 255 || mb_strlen((string) $request->input('contact', '')) > 255) {
                return $this->refusedWith(__('Write a shorter name or contact.'));
            }

            try {
                // Owner 2026-12-17: the group or project is a must; the money is added once the person has joined.
                $place = app(InvestorPlacementService::class)->resolve((string) $request->input('place', ''));
                $result = app(InviteService::class)->invite($company, (string) $request->input('contact', ''), $name === '' ? null : $name, $this->user($request), $place);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json([
                'ok' => true,
                'message' => $result['sent'] ? __('Invite sent') : __('Invite made, but it could not be sent. Share this link yourself:'),
                'sent' => (bool) $result['sent'],
                'link' => $result['link'],
                'company' => (string) $company->name,
                'valid_days' => InvestorInvite::VALID_DAYS,
            ]);
        });
    }

    public function inviteRevoke(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.portal_manage', function () use ($request, $id): JsonResponse {
            $invite = InvestorInvite::query()->findOrFail($id);

            if (! $invite->isUsable()) {
                return $this->refusedWith(__('This invite cannot be cancelled now.'));
            }

            return $this->decide(fn () => app(InviteService::class)->revoke($invite, $this->user($request)), __('Invite cancelled'));
        });
    }

    // ---- O19 All companies ---------------------------------------------

    /** Each company's own figures, read under that company only (AllCompaniesFigures), never added across currencies. */
    public function companies(Request $request): JsonResponse
    {
        $rows = app(AllCompaniesFigures::class)->perCompany($this->companies->for($this->user($request)));

        return response()->json([
            'ok' => true,
            'items' => array_map(fn (array $row): array => [
                ...$this->companyKeys($row['company']),
                'invested' => $this->decimal($row['invested']),
                'capital_at_work' => $this->decimal($row['capital_at_work']),
                'received_this_month' => $this->decimal($row['received_this_month']),
                'profit_paid_this_month' => $this->decimal($row['profit_paid_this_month']),
                'payouts_due' => $this->decimal($row['payouts_due']),
                'payouts_due_count' => (int) $row['payouts_due_count'],
                'new_investors' => (int) $row['new_investors'],
                'waiting' => array_values(array_map(fn (array $line): array => [
                    'key' => (string) $line['key'],
                    'label' => (string) $line['label'],
                    'count' => (int) $line['count'],
                    'tone' => (string) $line['tone'],
                ], array_filter($row['waiting'], fn (array $line): bool => (int) $line['count'] > 0))),
                'projects' => array_map(fn (array $line): array => [
                    'id' => (int) $line['project']->getKey(),
                    'name' => (string) $line['project']->name,
                    'status' => (string) $line['project']->status,
                    'invested' => $this->decimal($line['invested']),
                ], $row['projects']),
            ], $rows),
        ]);
    }

    // ---- Helpers -------------------------------------------------------

    /**
     * The uploaded pictures of one field, in order; null when one could not be read.
     *
     * @return list<UploadedFile>|null
     */
    protected function images(Request $request, string $field): ?array
    {
        $files = $request->file($field) ?? [];
        $files = is_array($files) ? array_values($files) : [$files];

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                return null;
            }
        }

        return $files;
    }

    /** @return array<string, mixed> */
    protected function inviteRow(InvestorInvite $invite): array
    {
        return [
            'id' => (int) $invite->getKey(),
            'contact' => (string) $invite->contact,
            'contact_type' => (string) $invite->contact_type,
            'name' => $invite->name,
            'place' => ($place = $invite->group ?? $invite->project) ? app(InvestorPlacementService::class)->label($place) : null,
            'status' => match (true) {
                $invite->used_at !== null => 'joined',
                $invite->revoked_at !== null => 'cancelled',
                $invite->expires_at->isPast() => 'expired',
                default => 'waiting',
            },
            'status_label' => $invite->statusLabel(),
            'works_until' => $invite->expires_at?->toDateString(),
            'sent_by' => $invite->inviter?->name,
            'sent_at' => $invite->created_at?->toIso8601String(),
            'can_cancel' => $invite->isUsable(),
        ];
    }

    /** Runs a service step; its refusals come back as the ERP's own words. */
    protected function decide(callable $work, string $message): JsonResponse
    {
        try {
            $work();
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        } catch (RuntimeException $exception) {
            return $this->refusedWith(__($exception->getMessage()));
        }

        return response()->json(['ok' => true, 'message' => $message]);
    }

    protected function refusedWith(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }
}
