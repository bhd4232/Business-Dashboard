<?php

namespace App\Filament\Resources\WebsiteFormCaptures\Tables;

use App\Filament\Resources\WebsiteFormCaptures\Actions\FormCaptureActions;
use App\Models\WebsiteFormCapture;
use App\Support\Lang;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WebsiteFormCapturesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'lead']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Visitor'))
                    ->searchable()
                    ->placeholder(__('No name'))
                    ->description(fn (WebsiteFormCapture $record): string => collect([$record->phone, $record->email])->filter()->implode(' · ')),
                TextColumn::make('form_id')
                    ->label(__('Form'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(WebsiteFormCapture::FORMS[$state] ?? $state))
                    ->description(fn (WebsiteFormCapture $record): ?string => $record->product_name),
                TextColumn::make('page_path')
                    ->label(__('Page'))
                    ->limit(40)
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(WebsiteFormCapture::STATUSES)[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        WebsiteFormCapture::STATUS_ABANDONED => 'danger',
                        WebsiteFormCapture::STATUS_CAPTURED => 'warning',
                        WebsiteFormCapture::STATUS_CONTACTED => 'info',
                        WebsiteFormCapture::STATUS_CONVERTED => 'success',
                        default => 'gray',
                    })
                    ->description(fn (WebsiteFormCapture $record): ?string => $record->known_customer ? __('Already a lead or customer') : null),
                TextColumn::make('updated_at')
                    ->label(__('Last typed'))
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('form_id')->label(__('Form'))->options(Lang::map(WebsiteFormCapture::FORMS)),
            ])
            ->recordActions([
                FormCaptureActions::createLead()->button(),
                ViewAction::make()->button()->color('gray'),
                ActionGroup::make([
                    FormCaptureActions::markContacted(),
                    FormCaptureActions::dismiss(),
                    FormCaptureActions::markSpam(),
                ]),
            ]);
    }
}
