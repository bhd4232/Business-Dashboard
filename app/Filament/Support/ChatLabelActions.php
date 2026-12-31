<?php

namespace App\Filament\Support;

use App\Models\ChatLabel;
use App\Models\Conversation;
use App\Services\Crm\ChatLabelService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** The "Labels" window of one customer, shared by the Inbox and the WhatsApp sales list. */
class ChatLabelActions
{
    /**
     * @param  Closure(array<string, mixed>, ?Conversation): ?Conversation  $chat  the chat the window is about
     * @param  Closure(): void|null  $after  run once the labels are saved
     */
    public static function edit(Closure $chat, ?Closure $after = null): Action
    {
        $resolve = function (array $arguments, ?Conversation $record) use ($chat): Conversation {
            $found = $chat($arguments, $record);
            abort_unless($found instanceof Conversation, 404);

            return $found;
        };

        return Action::make('editLabels')
            ->label(__('Labels'))
            ->icon(Heroicon::OutlinedTag)
            ->color('gray')
            ->visible(fn (): bool => self::allowed())
            ->modalHeading(__('Labels'))
            ->modalSubmitActionLabel(__('Save'))
            ->fillForm(fn (array $arguments, ?Conversation $record): array => [
                'labels' => array_map('strval', app(ChatLabelService::class)->assignedIds($resolve($arguments, $record))),
                'color' => 'blue',
            ])
            ->schema(fn (array $arguments, ?Conversation $record): array => self::fields($resolve($arguments, $record)))
            ->action(function (array $data, array $arguments, ?Conversation $record) use ($resolve, $after): void {
                abort_unless(self::allowed(), 403);
                $chat = $resolve($arguments, $record);
                $service = app(ChatLabelService::class);
                $ids = (array) ($data['labels'] ?? []);

                if (filled($data['name'] ?? null)) {
                    $ids[] = $service->findOrCreate((int) $chat->company_id, (string) $data['name'], (string) ($data['color'] ?? 'blue'))->getKey();
                }

                $service->sync($chat, $ids, auth()->user());

                if ($after) {
                    $after();
                }

                Notification::make()->title(__('Labels saved.'))->success()->send();
            });
    }

    public static function allowed(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }

    /** @return array<int, mixed> */
    private static function fields(Conversation $chat): array
    {
        $options = ChatLabel::query()->where('company_id', $chat->company_id)->inUse()->orderBy('name')->pluck('name', 'id')->all();
        $others = collect(app(ChatLabelService::class)->chips([$chat])[$chat->getKey()] ?? [])
            ->where('source', '!=', 'erp')
            ->pluck('name')
            ->implode(', ');

        return [
            CheckboxList::make('labels')
                ->label(__('Labels'))
                ->options($options)
                ->columns(['default' => 1, 'sm' => 2])
                ->visible($options !== []),
            TextEntry::make('others')
                ->label(__('Also on this customer'))
                ->state($others)
                ->infoTip(__('These come from the phone or are worked out from orders, so they are not changed here. Change a phone label in the WhatsApp Business app.'))
                ->visible($others !== ''),
            TextInput::make('name')
                ->label(__('New label'))
                ->maxLength(100),
            Select::make('color')
                ->label(__('Colour'))
                ->options(collect(ChatLabel::COLORS)->map(fn (string $name): string => __($name))->all())
                ->selectablePlaceholder(false),
        ];
    }
}
