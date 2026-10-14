<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Modules\Customer\Infrastructure\CountryOptions;

/**
 * Address fields shared by the "Addresses" relation manager and the repeater on the create page.
 */
final class AddressForm
{
    /**
     * @return list<Section|Grid>
     */
    public static function components(): array
    {
        return [
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('label')->label(__('customer::addresses.fields.label'))->maxLength(64)
                    ->placeholder(__('customer::addresses.placeholders.label')),
                TextInput::make('company')->label(__('customer::addresses.fields.company'))->maxLength(255),
                TextInput::make('first_name')->label(__('customer::addresses.fields.first_name'))->maxLength(100),
                TextInput::make('last_name')->label(__('customer::addresses.fields.last_name'))->maxLength(100),
                Select::make('country_code')->label(__('customer::addresses.fields.country'))
                    ->options(fn (): array => app(CountryOptions::class)->active())
                    ->searchable()->required()
                    ->exists('loc_countries', 'code'),
                TextInput::make('region_code')->label(__('customer::addresses.fields.region'))->maxLength(10),
                TextInput::make('city')->label(__('customer::addresses.fields.city'))->required()->maxLength(128),
                TextInput::make('postcode')->label(__('customer::addresses.fields.postcode'))->maxLength(16),
                TextInput::make('line1')->label(__('customer::addresses.fields.line1'))->required()->maxLength(255)->columnSpanFull(),
                TextInput::make('line2')->label(__('customer::addresses.fields.line2'))->maxLength(255)->columnSpanFull(),
                TextInput::make('phone')->label(__('customer::addresses.fields.phone'))->tel()->regex('/^\+[1-9]\d{6,14}$/')
                    ->validationMessages(['regex' => __('customer::customers.validation.phone')])
                    ->helperText(__('customer::customers.hints.phone')),
                TextInput::make('tax_id')->label(__('customer::addresses.fields.tax_id'))->maxLength(32),
            ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Toggle::make('is_default_billing')->label(__('customer::addresses.fields.default_billing')),
                Toggle::make('is_default_shipping')->label(__('customer::addresses.fields.default_shipping')),
            ]),
        ];
    }
}
