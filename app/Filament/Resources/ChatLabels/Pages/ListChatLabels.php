<?php

namespace App\Filament\Resources\ChatLabels\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ChatLabels\ChatLabelResource;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Models\ConversationChannel;
use App\Services\CompanyContext;
use App\Services\Crm\ChatLabelService;
use App\Services\WhatsAppWeb\WhatsAppWebBridgeClient;
use App\Services\WhatsAppWeb\WhatsAppWebBridgeException;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;

class ListChatLabels extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ChatLabelResource::class;

    public function getTitle(): string
    {
        return __('Chat labels');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Chat labels'),
            __('Labels put on customers, to find them in the Inbox and the WhatsApp sales list. A label stays with the customer\'s number, in all of their chats. Labels of a number linked by QR code are copied from its WhatsApp Business app: add, rename and remove those on the phone. Labels added here are not sent to the phone. Repeat customer, New order and Reseller are worked out from orders by themselves.'),
        );
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(ChatLabelResource::class),
            $this->automaticLabelsAction(),
            $this->readPhoneLabelsAction(),
            CreateAction::make()
                ->label(__('New label'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }

    protected function automaticLabelsAction(): Action
    {
        return Action::make('automaticLabels')
            ->label(__('Automatic labels'))
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->visible(fn (): bool => $this->canManage() && app(CompanyContext::class)->company() !== null)
            ->fillForm(fn (): array => app(ChatLabelService::class)->settings(app(CompanyContext::class)->company()))
            ->schema([
                TextInput::make('repeat_orders')
                    ->label(__('Orders that make a repeat customer'))
                    ->integer()
                    ->minValue(2)
                    ->maxValue(1000)
                    ->required(),
                TextInput::make('new_order_days')
                    ->label(__('Days an order counts as new'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(365)
                    ->infoTip(__('A customer whose last order is within this many days gets the New order label. Leave empty to not use it. Cancelled, returned and refunded orders do not count.')),
            ])
            ->action(function (array $data): void {
                abort_unless($this->canManage(), 403);
                app(ChatLabelService::class)->saveSettings(app(CompanyContext::class)->company(), $data);
                Notification::make()->title(__('Saved.'))->success()->send();
            });
    }

    /** Asks each QR-linked number for its labels again. */
    protected function readPhoneLabelsAction(): Action
    {
        return Action::make('readPhoneLabels')
            ->label(__('Read labels from the phone'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (): bool => $this->canManage() && $this->webChannels()->isNotEmpty())
            ->action(function (): void {
                abort_unless($this->canManage(), 403);
                $asked = 0;
                $problem = null;

                foreach ($this->webChannels() as $channel) {
                    try {
                        $asked += (int) app(WhatsAppWebBridgeClient::class)->readLabels($channel);
                    } catch (WhatsAppWebBridgeException $exception) {
                        $problem = $exception->getMessage();
                    }
                }

                if ($asked > 0) {
                    Notification::make()->title(__('Reading the labels of :count numbers. They appear here in a minute or two.', ['count' => BanglaDigits::number($asked)]))->success()->send();

                    return;
                }

                Notification::make()->title($problem ?? __('No QR-linked number is connected right now.'))->warning()->send();
            });
    }

    private function webChannels(): Collection
    {
        return ConversationChannel::query()->where('connection_type', 'web')->where('is_active', true)->get();
    }

    private function canManage(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }
}
