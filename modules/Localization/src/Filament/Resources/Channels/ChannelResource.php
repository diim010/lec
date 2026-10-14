<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Channels;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Localization\Domain\Enums\ChannelType;
use Modules\Localization\Domain\Models\Channel;
use Modules\Localization\Filament\Resources\Channels\Pages\CreateChannel;
use Modules\Localization\Filament\Resources\Channels\Pages\EditChannel;
use Modules\Localization\Filament\Resources\Channels\Pages\ListChannels;
use Modules\Localization\Filament\Resources\Channels\Schemas\ChannelForm;

final class ChannelResource extends Resource
{
    protected static ?string $model = Channel::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('localization::navigation.channels');
    }

    public static function getModelLabel(): string
    {
        return __('localization::channels.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('localization::channels.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return ChannelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('name')->label(__('localization::fields.name'))
                    ->description(fn (Channel $r): string => $r->code.($r->hostname ? " · {$r->hostname}" : ''))
                    ->searchable(['code', 'hostname']),
                TextColumn::make('type')->label(__('localization::channels.type'))->badge(),
                TextColumn::make('default_locale')->label(__('localization::channels.locales'))
                    ->formatStateUsing(fn (Channel $r): string => implode(' · ', array_map(fn (string $l): string => $l === $r->default_locale ? strtoupper($l).'★' : strtoupper($l), $r->locales))),
                TextColumn::make('default_currency')->label(__('localization::channels.currencies'))
                    ->formatStateUsing(fn (Channel $r): string => implode(' · ', array_map(fn (string $c): string => $c === $r->default_currency ? $c.'★' : $c, $r->currencies))),
                TextColumn::make('tax_mode')->label(__('localization::channels.tax_mode'))->badge()->color('gray'),
                IconColumn::make('is_default')->label(__('localization::fields.is_default'))->boolean()->trueIcon(Heroicon::Star)->falseIcon(null)->alignCenter(),
                ToggleColumn::make('is_active')->label(__('localization::fields.is_active'))->disabled(fn (Channel $r): bool => $r->is_default),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('localization::channels.type'))->options(ChannelType::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    DeleteAction::make()->hidden(fn (Channel $r): bool => ! $r->isDeletable()),
                    RestoreAction::make(),
                ]),
            ]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListChannels::route('/'),
            'create' => CreateChannel::route('/create'),
            'edit' => EditChannel::route('/{record}/edit'),
        ];
    }
}
