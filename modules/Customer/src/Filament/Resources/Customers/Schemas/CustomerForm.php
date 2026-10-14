<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Infrastructure\UniqueCustomerEmail;

final class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('customer')
                ->persistTabInQueryString()
                ->tabs([
                    Tab::make(__('customer::customers.tabs.profile'))
                        ->icon(Heroicon::OutlinedIdentification)
                        ->schema([
                            ToggleButtons::make('type')->label(__('customer::customers.fields.type'))
                                ->options(CustomerType::class)->inline()->required()->live()
                                ->default(CustomerType::Person->value)
                                ->helperText(__('customer::customers.hints.type')),
                            Grid::make(['default' => 1, 'sm' => 2])->schema([
                                TextInput::make('first_name')->label(__('customer::customers.fields.first_name'))->required()->maxLength(100),
                                TextInput::make('last_name')->label(__('customer::customers.fields.last_name'))->required()->maxLength(100),
                                TextInput::make('email')->label(__('customer::customers.fields.email'))->email()->required()->maxLength(255)
                                    ->rule(fn (?Customer $record): UniqueCustomerEmail => new UniqueCustomerEmail($record?->id))
                                    ->helperText(__('customer::customers.hints.email')),
                                TextInput::make('phone')->label(__('customer::customers.fields.phone'))->tel()
                                    ->regex('/^\+[1-9]\d{6,14}$/')
                                    ->validationMessages(['regex' => __('customer::customers.validation.phone')])
                                    ->helperText(__('customer::customers.hints.phone')),
                                Select::make('group_id')->label(__('customer::customers.fields.group'))
                                    ->options(fn (): array => self::groupOptions())
                                    ->default(fn (): ?int => CustomerGroup::query()->where('is_default', true)->value('id'))
                                    ->required()->native(false)
                                    ->helperText(__('customer::customers.hints.group')),
                                Toggle::make('is_active')->label(__('customer::customers.fields.is_active'))->default(true)->inline(false)
                                    ->helperText(__('customer::customers.hints.is_active')),
                            ]),
                            Textarea::make('notes')->label(__('customer::customers.fields.notes'))->rows(3)->maxLength(5000)
                                ->helperText(__('customer::customers.hints.notes')),
                        ]),
                    Tab::make(__('customer::customers.tabs.addresses'))
                        ->icon(Heroicon::OutlinedMapPin)
                        ->visibleOn('create')
                        ->schema([
                            Repeater::make('addresses')->hiddenLabel()
                                ->schema(AddressForm::components())
                                ->defaultItems(0)->maxItems(20)->collapsible()
                                ->itemLabel(fn (array $state): ?string => $state['label'] ?? $state['city'] ?? null)
                                ->addActionLabel(__('customer::addresses.actions.add'))
                                ->helperText(__('customer::addresses.hints.first_is_default')),
                        ]),
                    Tab::make(__('customer::customers.tabs.business'))
                        ->icon(Heroicon::OutlinedBuildingOffice2)
                        ->visible(fn (Get $get): bool => self::isBusiness($get('type')))
                        ->schema([
                            TextInput::make('tax_id')->label(__('customer::customers.fields.tax_id'))->maxLength(32)
                                ->helperText(__('customer::customers.hints.tax_id')),
                        ]),
                    Tab::make(__('customer::customers.tabs.preferences'))
                        ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                        ->schema([
                            Section::make(__('customer::customers.sections.preferences'))->compact()->columns(['default' => 1, 'sm' => 3])->schema([
                                Select::make('locale')->label(__('customer::customers.fields.locale'))
                                    ->options(fn (): array => self::localeOptions())->native(false)
                                    ->helperText(__('customer::customers.hints.locale')),
                                Select::make('currency')->label(__('customer::customers.fields.currency'))
                                    ->options(fn (): array => app(CurrencyProvider::class)->activeOptions())->native(false)
                                    ->helperText(__('customer::customers.hints.currency')),
                                DatePicker::make('birth_date')->label(__('customer::customers.fields.birth_date'))
                                    ->maxDate(now()->subDay())->native(false),
                            ]),
                            Section::make(__('customer::customers.sections.consent'))
                                ->description(__('customer::customers.hints.consent'))
                                ->compact()
                                ->schema([
                                    Toggle::make('accepts_marketing')->label(__('customer::customers.fields.accepts_marketing')),
                                    Text::make(fn (?Customer $record): string => __('customer::customers.consent.given_at', [
                                        'date' => $record?->marketing_consent_at?->isoFormat('LLL'),
                                    ]))->color('success')->visible(fn (?Customer $record): bool => $record?->marketing_consent_at !== null),
                                ]),
                        ]),
                ]),
        ]);
    }

    /**
     * The state is a CustomerType instance when loaded from the model, a string once the user toggles it.
     */
    public static function isBusiness(mixed $state): bool
    {
        return ($state instanceof CustomerType ? $state : CustomerType::tryFrom((string) $state)) === CustomerType::Business;
    }

    /**
     * @return array<int, string>
     */
    public static function groupOptions(): array
    {
        return CustomerGroup::query()->orderBy('code')->get()
            ->mapWithKeys(fn (CustomerGroup $group): array => [$group->id => (string) $group->getTranslation('name', app()->getLocale())])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function localeOptions(): array
    {
        $codes = app(LocaleProvider::class)->active();

        return array_combine($codes, array_map('strtoupper', $codes));
    }
}
