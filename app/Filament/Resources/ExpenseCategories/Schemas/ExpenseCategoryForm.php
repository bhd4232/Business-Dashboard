<?php

namespace App\Filament\Resources\ExpenseCategories\Schemas;

use App\Support\CompanyScopedUnique;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ExpenseCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Category'))->columnSpanFull()->schema([
                TextInput::make('name')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, $set) => $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true, modifyRuleUsing: CompanyScopedUnique::rule())
                    ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')]),
                Toggle::make('is_active')->label(__('Active'))->default(true),
                Textarea::make('description')->rows(3)->columnSpanFull(),
            ])->columns(2),
        ]);
    }
}
