<?php

declare(strict_types=1);

namespace Modules\Marketing\Filament\Resources\Segments;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Marketing\Domain\Models\Segment;
use Modules\Marketing\Filament\Resources\Segments\Pages\ManageSegments;
use UnitEnum;

final class SegmentResource extends Resource
{
    protected static ?string $model = Segment::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('marketing::segments.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('marketing::segments.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('marketing::segments.fields.name'))->schema([
                TextInput::make('code')->label(__('marketing::segments.fields.code'))
                    ->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)->disabledOn('edit'),
                TranslatableTabs::make('name_translations')
                    ->fields(fn (string $locale, bool $isDefault) => [
                        TextInput::make("name.{$locale}")->label(__('marketing::segments.fields.name'))
                            ->required($isDefault)->maxLength(150)->rule('string'),
                    ])
                    ->tracked(['name']),
            ]),
            Section::make(__('marketing::segments.fields.conditions'))->schema([
                Repeater::make('conditions')
                    ->label(__('marketing::segments.fields.conditions'))
                    ->schema([
                        Select::make('type')->options([
                            'customer_group_in' => 'Customer group',
                            'customer_type_in' => 'Customer type',
                            'accepts_marketing' => 'Marketing consent',
                            'segment_in' => 'Segment',
                        ])->required(),
                        TextInput::make('value')->label(__('marketing::promotions.condition.value'))->maxLength(255),
                    ])
                    ->itemLabel(fn (array $state): ?string => isset($state['type']) ? (string) $state['type'] : null)
                    ->collapsible()->collapsed()->defaultItems(0)->columnSpanFull(),
                Toggle::make('is_active')->label(__('marketing::segments.fields.is_active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('marketing::segments.fields.code'))->searchable()->badge(),
                TextColumn::make('name')->label(__('marketing::segments.fields.name'))->searchable(query: fn ($query, string $search) => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('conditions')->label(__('marketing::segments.fields.conditions'))->state(fn (Segment $r): string => (string) count(is_array($r->conditions) ? $r->conditions : [])),
                TextColumn::make('members_count')->label(__('marketing::segments.fields.customers'))->badge()->color('gray')->alignCenter(),
                IconColumn::make('is_active')->label(__('marketing::segments.fields.is_active'))->boolean()->alignCenter(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->withCount('members'))
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading(__('marketing::segments.empty.heading'))
            ->emptyStateDescription(__('marketing::segments.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageSegments::route('/')];
    }
}
