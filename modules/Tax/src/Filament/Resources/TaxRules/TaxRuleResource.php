<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxRules;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Tax\Domain\Enums\TaxRuleType;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Filament\Resources\TaxRules\Pages\CreateTaxRule;
use Modules\Tax\Filament\Resources\TaxRules\Pages\EditTaxRule;
use Modules\Tax\Filament\Resources\TaxRules\Pages\ListTaxRules;
use Modules\Tax\Support\RuleSummary;

final class TaxRuleResource extends Resource
{
    protected static ?string $model = TaxRule::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return __('tax::navigation.group');
    }

    public static function getModelLabel(): string
    {
        return __('tax::rules.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tax::rules.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Grid::make(1)->columnSpan(['lg' => 2])->schema([
                Section::make(__('tax::rules.sections.rule'))->schema([
                    TextInput::make('name')->label(__('tax::fields.name'))->required()->maxLength(255),
                    ToggleButtons::make('type')->label(__('tax::rules.type'))->options(TaxRuleType::class)->inline()->required()->live()
                        ->default(TaxRuleType::ReverseCharge->value),
                    TextInput::make('action.rate')->label(__('tax::rules.override_rate'))->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->required(fn (Get $get): bool => self::typeValue($get('type')) === TaxRuleType::RateOverride->value)
                        ->visible(fn (Get $get): bool => self::typeValue($get('type')) === TaxRuleType::RateOverride->value)
                        ->helperText(__('tax::rules.override_rate_hint')),
                ]),
                Section::make(__('tax::rules.sections.conditions'))
                    ->description(__('tax::rules.conditions_hint'))
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('conditions.customer_type')->label(__('tax::rules.customer_type'))
                                ->options(fn (): array => RuleSummary::customerTypeOptions())->placeholder(__('tax::rules.any')),
                            Select::make('conditions.tax_id_status')->label(__('tax::rules.tax_id_status'))
                                ->options(fn (): array => RuleSummary::taxIdStatusOptions())->placeholder(__('tax::rules.any')),
                            Select::make('conditions.both_in')->label(__('tax::rules.both_in'))
                                ->options(['EU' => __('tax::rules.eu')])->placeholder(__('tax::rules.any'))
                                ->helperText(__('tax::rules.both_in_hint')),
                            Select::make('conditions.buyer_outside')->label(__('tax::rules.buyer_outside'))
                                ->options(['EU' => __('tax::rules.eu')])->placeholder(__('tax::rules.any')),
                            Toggle::make('conditions.seller_country_ne_buyer')->label(__('tax::rules.cross_border'))
                                ->helperText(__('tax::rules.cross_border_hint')),
                            Toggle::make('conditions.has_exemption_certificate')->label(__('tax::rules.certificate'))
                                ->helperText(__('tax::rules.certificate_hint')),
                        ]),
                        Select::make('conditions.zone_ids')->label(__('tax::rules.zones'))->multiple()->searchable()
                            ->options(fn (): array => TaxZone::query()->orderBy('code')->get()->mapWithKeys(fn (TaxZone $z): array => [$z->id => "{$z->code} — {$z->getTranslation('name', app()->getLocale())}"])->all())
                            ->placeholder(__('tax::rules.any')),
                        Select::make('conditions.class_codes')->label(__('tax::rules.classes'))->multiple()->searchable()
                            ->options(fn (): array => TaxClass::query()->orderBy('code')->get()->mapWithKeys(fn (TaxClass $c): array => [$c->code => "{$c->code} — {$c->getTranslation('name', app()->getLocale())}"])->all())
                            ->placeholder(__('tax::rules.any')),
                    ]),
                Section::make(__('tax::rules.sections.legal_note'))
                    ->description(__('tax::rules.legal_note_hint'))
                    ->schema([
                        TranslatableTabs::make('legal_note_translations')->fields(fn (string $locale, bool $isDefault) => [
                            Textarea::make("legal_note.{$locale}")->label(__('tax::rules.legal_note'))->rows(2)->maxLength(500),
                        ]),
                    ]),
            ]),
            Grid::make(1)->columnSpan(['lg' => 1])->schema([
                Section::make(__('tax::rules.sections.status'))->schema([
                    Toggle::make('is_active')->label(__('tax::fields.is_active'))->default(true),
                    TextInput::make('priority')->label(__('tax::fields.priority'))->numeric()->integer()->default(0)->minValue(-32768)->maxValue(32767)
                        ->helperText(__('tax::rules.priority_hint')),
                    Toggle::make('stop_processing')->label(__('tax::rules.stop_processing'))->default(true)
                        ->helperText(__('tax::rules.stop_processing_hint')),
                ]),
                Section::make(__('tax::rules.sections.period'))->schema([
                    DatePicker::make('valid_from')->label(__('tax::rates.valid_from'))->native(false),
                    DatePicker::make('valid_to')->label(__('tax::rates.valid_to'))->native(false)->after('valid_from')
                        ->helperText(__('tax::rates.valid_to_hint')),
                ]),
                Callout::make(__('tax::rules.callout.heading'))->description(__('tax::rules.callout.description'))->info(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('name')->label(__('tax::fields.name'))->searchable()->wrap(),
                TextColumn::make('type')->label(__('tax::rules.type'))->badge(),
                TextColumn::make('conditions_summary')->label(__('tax::rules.sections.conditions'))
                    ->state(fn (TaxRule $r): array => RuleSummary::conditions($r))
                    ->badge()->color('gray')->limitList(4)->expandableLimitedList(),
                TextColumn::make('priority')->label(__('tax::fields.priority'))->alignCenter()->sortable(),
                ToggleColumn::make('is_active')->label(__('tax::fields.is_active')),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('tax::rules.type'))->options(TaxRuleType::class),
                TernaryFilter::make('is_active')->label(__('tax::fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([DeleteAction::make()]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck)
            ->emptyStateHeading(__('tax::rules.empty.heading'))
            ->emptyStateDescription(__('tax::rules.empty.description'))
            ->emptyStateActions([CreateAction::make()]);
    }

    /**
     * Drops blank conditions and fixes the action payload from the rule type before saving.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalise(array $data): array
    {
        $conditions = array_filter(
            (array) ($data['conditions'] ?? []),
            fn (mixed $value): bool => is_bool($value) ? $value : (is_array($value) ? $value !== [] : filled($value)),
        );

        if (isset($conditions['zone_ids'])) {
            $conditions['zone_ids'] = array_map('intval', $conditions['zone_ids']);
        }

        $type = self::typeValue($data['type'] ?? null);
        $rate = $type === TaxRuleType::RateOverride->value ? (string) ($data['action']['rate'] ?? '0') : '0';

        $data['conditions'] = $conditions;
        $data['action'] = ['rate' => $rate, 'reverse_charge' => $type === TaxRuleType::ReverseCharge->value];

        return $data;
    }

    public static function typeValue(mixed $type): ?string
    {
        return $type instanceof TaxRuleType ? $type->value : (is_string($type) ? $type : null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxRules::route('/'),
            'create' => CreateTaxRule::route('/create'),
            'edit' => EditTaxRule::route('/{record}/edit'),
        ];
    }
}
