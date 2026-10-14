<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Countries\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Components\TranslatableTabs;

final class RegionsRelationManager extends RelationManager
{
    protected static string $relationship = 'regions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('localization::countries.regions');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('code')->label(__('localization::fields.code'))->required()->maxLength(10)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('country_code', $this->getOwnerRecord()->getAttribute('code'))),
            TranslatableTabs::make('name_translations')->fields(fn (string $locale, bool $isDefault) => [
                TextInput::make("name.{$locale}")->label(__('localization::fields.name'))->required($isDefault),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('localization::fields.code'))->badge()->color('gray')->searchable(),
                TextColumn::make('name')->label(__('localization::fields.name')),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
