<?php

namespace App\Filament\Resources\Quotations\Tables;

use App\Models\Quotation;
use App\Services\Crm\LeadConversionService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\URL;
use App\Support\Lang;

class QuotationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('quotation_number')->label(__('Quotation #'))->searchable()->sortable(),
                TextColumn::make('lead.name')->label(__('Lead'))->placeholder('-')->searchable(),
                TextColumn::make('customer.name')->label(__('Customer'))->placeholder('-')->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'sent' => 'info',
                        'accepted' => 'success',
                        'rejected', 'expired' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('total_amount')->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('valid_until')->date()->placeholder('-')->sortable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(Lang::map(Quotation::STATUSES)),
            ])
            ->recordActions([
                EditAction::make(),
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
            ]);
    }
}
