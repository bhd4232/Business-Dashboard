<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\Company;
use App\Models\SupportChatMessage;
use App\Models\SupportChatThread;
use App\Services\CompanyContext;
use App\Services\SupportChat\SupportChatAccess;
use App\Services\SupportChat\SupportChatSettingsService;
use App\Services\SupportChat\SupportSurface;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Switch the support chat on per surface (website and each dashboard), set
 * its phone / WhatsApp numbers and saved answers, and read the recent chats
 * (19_SUPPORT_CHAT_PLAN.md). A person sees and changes only the surfaces
 * their permissions cover, so an investor's chat never shows up for someone
 * who cannot open the investor data.
 */
class SupportChatSettings extends Page
{
    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 11;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected string $view = 'filament.pages.support-chat-settings';

    /** @var array<string, array<string, mixed>> */
    public array $data = [];

    public string $tab = SupportSurface::WEBSITE;

    public bool $onlyPerson = false;

    public ?int $openThread = null;

    public static function getNavigationLabel(): string
    {
        return __('Support chat');
    }

    public function getTitle(): string
    {
        return __('Support chat');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Support chat'),
            __('Turn the support chat on per place, keep its phone/WhatsApp numbers and saved answers, and read only the chats your access covers.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-support-page'];
    }

    public static function canAccess(): bool
    {
        return SupportChatAccess::viewable(auth()->user()) !== [];
    }

    public function company(): ?Company
    {
        $context = app(CompanyContext::class);

        return $context->isAllCompanies() ? null : $context->company();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $company = $this->company();

        if (! $company) {
            return;
        }

        foreach (SupportChatAccess::viewable(auth()->user()) as $surface) {
            $this->data[$surface] = app(SupportChatSettingsService::class)->all($company, $surface);
            $this->data[$surface]['answers'] = array_pad($this->data[$surface]['answers'], count($this->data[$surface]['answers']) + 2, ['keywords' => '', 'answer' => '']);
        }
        $this->tab = array_key_first($this->data) ?? SupportSurface::WEBSITE;
    }

    /** @return array<string,string> */
    public function surfaces(): array
    {
        return array_intersect_key(SupportSurface::labels(), array_flip(SupportChatAccess::viewable(auth()->user())));
    }

    public function canManage(string $surface): bool
    {
        return SupportChatAccess::canManage(auth()->user(), $surface);
    }

    public function save(string $surface): void
    {
        abort_unless(SupportSurface::isValid($surface) && $this->canManage($surface), 403);

        $this->validate([
            "data.{$surface}.greeting" => ['nullable', 'string', 'max:300'],
            "data.{$surface}.phone" => ['nullable', 'string', 'max:30'],
            "data.{$surface}.whatsapp" => ['nullable', 'string', 'max:30'],
            "data.{$surface}.hours" => ['nullable', 'string', 'max:200'],
            "data.{$surface}.answers.*.keywords" => ['nullable', 'string', 'max:200'],
            "data.{$surface}.answers.*.answer" => ['nullable', 'string', 'max:1000'],
        ]);

        $company = $this->company();
        abort_if($company === null, 404);

        app(SupportChatSettingsService::class)->save($company, $surface, $this->data[$surface]);
        Notification::make()->title(__('Saved'))->success()->send();
    }

    public function toggleThread(int $id): void
    {
        $this->openThread = $this->openThread === $id ? null : $id;
    }

    /** The newest chats of the surfaces this person may read, never any other. */
    public function threads(): Collection
    {
        $allowed = SupportChatAccess::viewable(auth()->user());
        $company = $this->company();

        return SupportChatThread::query()
            ->where('company_id', $company?->getKey())
            ->whereIn('surface', $allowed)
            ->when($this->onlyPerson, fn ($query) => $query->whereNotNull('asked_person_at'))
            ->whereHas('messages', fn ($query) => $query->where('role', 'user'))
            ->latest('last_message_at')->limit(30)->get();
    }

    /** @return Collection<int,SupportChatMessage> */
    public function messagesOf(int $threadId): Collection
    {
        $thread = SupportChatThread::query()->whereKey($threadId)
            ->where('company_id', $this->company()?->getKey())
            ->whereIn('surface', SupportChatAccess::viewable(auth()->user()))->first();

        return $thread
            ? SupportChatMessage::query()->where('thread_id', $thread->getKey())->where('surface', $thread->surface)->orderBy('id')->limit(100)->get()
            : collect();
    }
}
