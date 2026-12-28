<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\CompanyFaq;
use App\Models\Conversation;
use App\Models\ConversationModeEvent;
use App\Models\KnowledgeDocument;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Chats the AI gave to the team because it had no verified answer
 * (16_AI_INBOX_CONTROL_PLANE_PLAN.md §4.5), for the last 30 days. A saved FAQ
 * answer is what lets the AI answer the same question next time.
 */
class UnansweredQuestions extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 12;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected string $view = 'filament.pages.unanswered-questions';

    public static function getNavigationLabel(): string
    {
        return __('Unanswered questions');
    }

    public function getTitle(): string
    {
        return __('Unanswered questions');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Unanswered questions'),
            __('Questions the AI handed to the team because no saved answer matched. Add a FAQ or knowledge document so it can answer next time.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-card-list-page', 'zz-unanswered-page'];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function canManage(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ConversationModeEvent::query()
                ->where('source', 'ai')
                ->where('reason', 'out_of_scope')
                ->where('created_at', '>=', now()->subDays(30))
                ->with('conversation'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(__('No unanswered questions in the last 30 days'))
            ->columns([
                TextColumn::make('created_at')->label(__('Customer'))
                    ->state(fn (ConversationModeEvent $record): string => $this->customerName($record))
                    ->weight('medium')
                    ->description(fn (ConversationModeEvent $record): string => LocalTime::todayOrDateTime($record->created_at, '—'))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        // A number may be typed in Bangla digits.
                        $term = BanglaDigits::toLatin($search);

                        return $query->whereHas('conversation', fn (Builder $conversation): Builder => $conversation
                            ->where(fn (Builder $any): Builder => $any
                                ->where('contact_name', 'like', "%{$term}%")
                                ->orWhere('contact_phone', 'like', "%{$term}%")));
                    }),

                // Under the question: why the AI did not answer it itself.
                TextColumn::make('question')->label(__('Customer asked'))
                    ->state(fn (ConversationModeEvent $record): ?string => $this->questionFor($record))
                    ->description(fn (ConversationModeEvent $record): ?string => $this->handoverReason($record->note))
                    ->placeholder('—')
                    ->wrap()
                    ->limit(180),

                ViewColumn::make('phone_card')
                    ->view('filament.unanswered-questions.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-unanswered-card-cell']),
            ])
            ->recordActions([
                Action::make('addFaq')->label(__('Add FAQ answer'))->icon(Heroicon::OutlinedPlusCircle)
                    ->button()
                    ->color('gray')
                    ->visible(fn (): bool => $this->canManage())
                    ->modalHeading(__('Add a FAQ answer'))
                    ->modalDescription(__('The answer is sent to the customer exactly as written when their message contains one of the keywords.'))
                    ->fillForm(fn (ConversationModeEvent $record): array => ['question' => mb_substr((string) $this->questionFor($record), 0, 255)])
                    ->schema([
                        TextInput::make('question')->label(__('Question'))->required()->maxLength(255),
                        Textarea::make('answer')->label(__('Answer'))->required()->rows(4)->maxLength(2000),
                        TextInput::make('keywords')->label(__('Keywords (comma separated)'))->maxLength(255)
                            ->infoTip(__('If a customer message contains one of these words, this answer is sent instantly.')),
                    ])
                    ->action(function (array $data): void {
                        abort_unless($this->canManage(), 403);
                        $companyId = (int) app(CompanyContext::class)->id();
                        CompanyFaq::query()->create([
                            'company_id' => $companyId,
                            'question' => $data['question'],
                            'answer' => $data['answer'],
                            'keywords' => $data['keywords'] ?? null,
                            'is_active' => true,
                        ]);
                        Cache::forget("crm:faq:{$companyId}");
                        Notification::make()->title(__('FAQ answer saved'))->success()->send();
                    }),
                ActionGroup::make([
                    Action::make('addKnowledge')->label(__('Add to knowledge base'))->icon(Heroicon::OutlinedBookOpen)
                        ->visible(fn (): bool => $this->canManage())
                        ->modalHeading(__('Add to knowledge base'))
                        ->modalDescription(__('The AI can find this text when a customer asks something similar. It is sent to the customer exactly as written, so use full sentences with the real numbers.'))
                        ->fillForm(fn (ConversationModeEvent $record): array => ['title' => mb_substr((string) $this->questionFor($record), 0, 255)])
                        ->schema([
                            TextInput::make('title')->label(__('Title'))->required()->maxLength(255),
                            Textarea::make('content')->label(__('Content'))->required()->rows(6)->maxLength(KnowledgeDocument::MAX_CONTENT),
                        ])
                        ->action(function (array $data): void {
                            abort_unless($this->canManage(), 403);
                            KnowledgeDocument::query()->create([
                                'company_id' => (int) app(CompanyContext::class)->id(),
                                'title' => $data['title'],
                                'content' => $data['content'],
                                'is_active' => true,
                            ]);
                            Notification::make()->title(__('Knowledge document saved'))->success()->send();
                        }),
                    Action::make('inbox')->label(__('Open inbox'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                        ->url(fn (ConversationModeEvent $record): string => Inbox::getUrl(['conversation' => $record->conversation_id, 'status' => 'all'])),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ]);
    }

    protected function customerName(ConversationModeEvent $event): string
    {
        return $event->conversation?->profileDisplayName() ?? '—';
    }

    /**
     * Why the chat was handed over. What the app itself wrote is said in the reader's language; the AI's own words stay
     * as they were written.
     */
    protected function handoverReason(?string $note): ?string
    {
        $note = trim((string) $note);

        if (preg_match('/^AI confidence (\d+(?:\.\d+)?) below threshold\.$/', $note, $match)) {
            return __('The AI was only :percent% sure of its answer.', ['percent' => BanglaDigits::number((int) round((float) $match[1] * 100))]);
        }

        return match ($note) {
            '' => null,
            'AI flagged the question for a human.', 'AI requested a human.' => __('The AI asked for a person to answer this.'),
            default => $note,
        };
    }

    /** The customer's last message at the time the AI handed the chat over. */
    protected function questionFor(ConversationModeEvent $event): ?string
    {
        $conversation = $event->conversation;
        if (! $conversation instanceof Conversation) {
            return null;
        }

        return $conversation->messages()
            ->where('direction', 'incoming')
            ->where('sent_at', '<=', $event->created_at)
            ->latest('sent_at')->latest('id')
            ->value('body');
    }
}
