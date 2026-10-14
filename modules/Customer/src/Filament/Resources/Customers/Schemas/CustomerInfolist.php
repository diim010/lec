<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Customer;

final class CustomerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Callout::make(__('customer::customers.anonymized.heading'))
                ->description(__('customer::customers.anonymized.description'))
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->danger()
                ->visible(fn (Customer $record): bool => $record->isAnonymized()),

            Section::make()->schema([
                Flex::make([
                    Grid::make(1)->gap(false)->schema([
                        TextEntry::make('full_name')->hiddenLabel()->size(TextSize::Large)->weight(FontWeight::Bold)->copyable(),
                        TextEntry::make('email')->hiddenLabel()->icon(Heroicon::OutlinedEnvelope)->copyable()->color('gray'),
                        TextEntry::make('phone')->hiddenLabel()->icon(Heroicon::OutlinedPhone)->color('gray')->placeholder('—')->copyable(),
                    ]),
                    Grid::make(1)->gap(false)->schema([
                        TextEntry::make('type')->hiddenLabel()->badge(),
                        TextEntry::make('status')->hiddenLabel()->badge(),
                        TextEntry::make('group.name')->hiddenLabel()->badge()->color('primary')->icon(Heroicon::OutlinedTag)
                            ->tooltip(__('customer::customers.fields.group')),
                    ])->grow(false),
                ])->from('md'),
            ]),

            Section::make(__('customer::customers.sections.kpi'))
                ->description(__('customer::customers.kpi.pending'))
                ->icon(Heroicon::OutlinedChartBar)
                ->collapsible()
                ->columns(['default' => 1, 'sm' => 3])
                ->schema([
                    TextEntry::make('kpi_orders')->label(__('customer::customers.kpi.orders'))->state('—'),
                    TextEntry::make('kpi_ltv')->label(__('customer::customers.kpi.ltv'))->state('—'),
                    TextEntry::make('kpi_last_order')->label(__('customer::customers.kpi.last_order'))->state('—'),
                ]),

            Section::make(__('customer::customers.sections.details'))
                ->icon(Heroicon::OutlinedIdentification)
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->schema([
                    TextEntry::make('tax_id')->label(__('customer::customers.fields.tax_id'))->placeholder('—')->copyable()
                        ->visible(fn (Customer $record): bool => $record->type === CustomerType::Business),
                    TextEntry::make('locale')->label(__('customer::customers.fields.locale'))->placeholder('—')->formatStateUsing(fn (?string $state): ?string => $state ? strtoupper($state) : null),
                    TextEntry::make('currency')->label(__('customer::customers.fields.currency'))->placeholder('—'),
                    TextEntry::make('birth_date')->label(__('customer::customers.fields.birth_date'))->date()->placeholder('—'),
                    IconEntry::make('accepts_marketing')->label(__('customer::customers.fields.accepts_marketing'))->boolean(),
                    TextEntry::make('marketing_consent_at')->label(__('customer::customers.fields.marketing_consent_at'))->dateTime()->placeholder('—'),
                    TextEntry::make('created_at')->label(__('customer::customers.fields.created_at'))->since()->dateTimeTooltip(),
                    TextEntry::make('anonymized_at')->label(__('customer::customers.fields.anonymized_at'))->dateTime()
                        ->visible(fn (Customer $record): bool => $record->isAnonymized()),
                    TextEntry::make('notes')->label(__('customer::customers.fields.notes'))->placeholder('—')->columnSpanFull()
                        ->visible(fn (Customer $record): bool => ! $record->isAnonymized()),
                ]),
        ]);
    }
}
