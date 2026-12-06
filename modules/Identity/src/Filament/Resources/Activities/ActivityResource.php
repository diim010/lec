<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Activities;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\NavigationGroup;
use Modules\Identity\Filament\Resources\Activities\Pages\ListActivities;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/**
 * Read-only audit trail. Rows open in a slide-over with before/after diff.
 */
final class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('identity::activity.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('identity::activity.plural');
    }

    /**
     * Filament title-cases the plural model label by default, which turns
     * Russian menu copy into "Журнал Аудита". The menu uses sentence case.
     */
    public static function getNavigationLabel(): string
    {
        return __('identity::activity.plural');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('event')->label(__('identity::activity.fields.event'))->badge(),
                TextEntry::make('subject_type')->label(__('identity::activity.fields.subject'))->formatStateUsing(fn (?string $state): string => class_basename((string) $state)),
                TextEntry::make('causer.name')->label(__('identity::activity.fields.causer'))->placeholder(__('identity::activity.system')),
                TextEntry::make('created_at')->label(__('identity::activity.fields.created_at'))->dateTime(),
            ]),
            KeyValueEntry::make('attribute_changes.old')->label(__('identity::activity.fields.old'))->placeholder('—'),
            KeyValueEntry::make('attribute_changes.attributes')->label(__('identity::activity.fields.new'))->placeholder('—'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('causer'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('identity::activity.fields.created_at'))->dateTime()->sortable(),
                TextColumn::make('event')->label(__('identity::activity.fields.event'))->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'created' => 'success', 'deleted' => 'danger', 'updated' => 'warning', default => 'gray',
                    }),
                TextColumn::make('subject_type')->label(__('identity::activity.fields.subject'))
                    ->formatStateUsing(fn (?string $state): string => class_basename((string) $state))
                    ->description(fn (Activity $record): string => '#'.$record->subject_id),
                TextColumn::make('description')->label(__('identity::activity.fields.description'))->limit(60)->searchable(),
                TextColumn::make('causer.name')->label(__('identity::activity.fields.causer'))->placeholder(__('identity::activity.system')),
            ])
            ->filters([
                SelectFilter::make('event')->label(__('identity::activity.fields.event'))
                    ->options(['created' => 'created', 'updated' => 'updated', 'deleted' => 'deleted', 'restored' => 'restored']),
                SelectFilter::make('subject_type')->label(__('identity::activity.fields.subject'))
                    ->options(fn (): array => Activity::query()->distinct()->pluck('subject_type')->filter()
                        ->mapWithKeys(fn (string $t): array => [$t => class_basename($t)])->all()),
            ])
            ->recordActions([
                ViewAction::make()->slideOver(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
        ];
    }
}
