<?php

namespace App\Filament\Resources\Quotations\Tables;

use App\Models\Quotation;
use App\Services\Crm\LeadConversionService;
use App\Support\BanglaDigits;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use App\Support\Lang;

class QuotationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('items'))
            ->columns([
                TextColumn::make('quotation_number')
                    ->label(__('Quotation'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Quotation $record): string => trim(($record->created_at?->localFormat('d M Y') ?? '').' · '.trans_choice(':count item|:count items', (int) $record->items_count, ['count' => BanglaDigits::number((int) $record->items_count)]))),

                TextColumn::make('party')
                    ->label(__('Customer'))
                    ->state(fn (Quotation $record): string => $record->customer?->name ?: ($record->lead?->name ?: '—'))
                    ->description(function (Quotation $record): string {
                        if ($record->customer) {
                            return $record->customer->phone ?: __('Customer');
                        }

                        return $record->lead ? __('Lead') : __('No customer or lead');
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = '%'.$search.'%';

                        return $query->where(fn (Builder $query): Builder => $query
                            ->whereHas('customer', fn (Builder $customer): Builder => $customer
                                ->where('name', 'like', $term)
                                ->orWhere('phone', 'like', $term))
                            ->orWhereHas('lead', fn (Builder $lead): Builder => $lead
                                ->where('name', 'like', $term)
                                ->orWhere('phone', 'like', $term)));
                    }),

                TextColumn::make('valid_until')
                    ->label(__('Valid until'))
                    ->date('d M Y')
                    ->placeholder('—')
                    ->sortable()
                    ->description(function (Quotation $record): string {
                        if (! $record->valid_until) {
                            return '—';
                        }

                        $days = (int) today()->diffInDays($record->valid_until, false);

                        return $days < 0 ? __('Expired') : __(':count days left', ['count' => BanglaDigits::number($days)]);
                    }),

                TextColumn::make('total_amount')
                    ->label(__('Total'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (Quotation $record): string => __('After discount')),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Quotation::STATUSES[$state] ?? ucfirst($state)))
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'sent' => 'info',
                        'accepted' => 'success',
                        'rejected', 'expired' => 'danger',
                        default => 'gray',
                    }),

                ViewColumn::make('phone_card')
                    ->view('filament.quotations.list-card')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-quotation-card-cell']),
            ])
            ->filters([
                Filter::make('expiring_this_week')
                    ->label(__('Expiring this week'))
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', 'sent')
                        ->whereDate('valid_until', '>=', today())
                        ->whereDate('valid_until', '<=', today()->addDays(7))),
            ])
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('gray')
                    ->label(__('Edit')),

                ActionGroup::make([
                    Action::make('markSent')
                        ->label(__('Mark Sent'))
                        ->icon(Heroicon::OutlinedPaperAirplane)
                        ->color('info')
                        ->visible(fn (Quotation $record): bool => $record->status === 'draft')
                        ->requiresConfirmation()
                        ->action(fn (Quotation $record) => $record->update(['status' => 'sent'])),
                    Action::make('markAccepted')
                        ->label(__('Mark Accepted'))
                        ->icon(Heroicon::OutlinedCheck)
                        ->color('success')
                        ->visible(fn (Quotation $record): bool => $record->status === 'sent')
                        ->requiresConfirmation()
                        ->action(fn (Quotation $record) => $record->update(['status' => 'accepted'])),
                    Action::make('markRejected')
                        ->label(__('Mark Rejected'))
                        ->icon(Heroicon::OutlinedXMark)
                        ->color('danger')
                        ->visible(fn (Quotation $record): bool => in_array($record->status, ['sent', 'accepted'], true) && ! $record->converted_order_id)
                        ->requiresConfirmation()
                        ->action(fn (Quotation $record) => $record->update(['status' => 'rejected'])),
                    Action::make('convertToOrder')
                        ->label(__('Convert to Order'))
                        ->icon(Heroicon::OutlinedShoppingCart)
                        ->color('success')
                        ->visible(fn (Quotation $record): bool => $record->status === 'accepted' && ! $record->converted_order_id)
                        ->requiresConfirmation()
                        ->action(function (Quotation $record): void {
                            $order = app(LeadConversionService::class)->convertQuotationToOrder($record);
                            Notification::make()
                                ->title(__('Order :number created from quotation.', ['number' => $order->order_number]))
                                ->success()
                                ->send();
                        }),
                    Action::make('publicLink')
                        ->label(__('Public Link'))
                        ->icon(Heroicon::OutlinedLink)
                        ->url(fn (Quotation $record): string => URL::signedRoute('quotation.public', ['quotationNumber' => $record->quotation_number]))
                        ->visible(fn (Quotation $record): bool => in_array($record->status, ['sent', 'accepted'], true))
                        ->openUrlInNewTab(),
                    Action::make('shareWhatsApp')
                        ->label(__('Share on WhatsApp'))
                        ->icon(Heroicon::OutlinedShare)
                        ->url(function (Quotation $record): string {
                            $link = URL::signedRoute('quotation.public', ['quotationNumber' => $record->quotation_number]);
                            $text = "আপনার কোটেশন দেখুন: {$link}";
                            $phone = preg_replace('/\D/', '', $record->customer?->phone ?? $record->lead?->phone ?? '');
                            $phone = str_starts_with($phone, '0') ? '88'.$phone : $phone;

                            return "https://wa.me/{$phone}?text=".urlencode($text);
                        })
                        ->visible(fn (Quotation $record): bool => in_array($record->status, ['sent', 'accepted'], true) && filled($record->customer?->phone ?? $record->lead?->phone))
                        ->openUrlInNewTab(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (Quotation $record): bool => in_array($record->status, ['draft', 'sent', 'accepted'], true)),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
