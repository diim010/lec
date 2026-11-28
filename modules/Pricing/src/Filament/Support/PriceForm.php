<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Support;

use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Modules\Core\Filament\Components\MoneyInput;
use Modules\Pricing\Domain\Models\PriceList;

/**
 * Fields of one price row (variant, tier, price, compare-at price, validity) shared by the price list
 * relation manager and the product "Prices" tab. Amounts are edited in major units and dehydrate to
 * minor units (MoneyInput).
 */
final class PriceForm
{
    /**
     * @param  Closure(Get): ?string  $currency  currency of the row (the list's currency)
     * @param  list<int>|null  $variantIds  restrict the variant picker (product tab)
     * @return list<Component>
     */
    public static function components(Closure $currency, bool $withList = false, ?array $variantIds = null, bool $variantLocked = false): array
    {
        $fields = [];

        if ($withList) {
            $fields[] = Select::make('price_list_id')
                ->label(__('pricing::prices.fields.price_list'))
                ->options(fn (): array => PricingLookups::priceListOptions())
                ->required()
                ->live()
                ->disabled($variantLocked)
                ->dehydrated();
        }

        $fields[] = Select::make('variant_id')
            ->label(__('pricing::prices.fields.variant'))
            ->searchable()
            ->required()
            ->disabled($variantLocked)
            ->dehydrated()
            ->getSearchResultsUsing(fn (string $search): array => PricingLookups::searchVariants($search, $variantIds))
            ->getOptionLabelUsing(fn (mixed $value): ?string => PricingLookups::variantLabels([(int) $value])[(int) $value] ?? null)
            ->options($variantIds === null ? null : fn (): array => PricingLookups::variantLabels($variantIds))
            ->helperText(__('pricing::prices.hints.variant'));

        $fields[] = Grid::make(['default' => 1, 'md' => 3])->schema([
            TextInput::make('min_quantity')
                ->label(__('pricing::prices.fields.min_quantity'))
                ->default('1')
                ->required()
                ->numeric()
                ->minValue(0.0001)
                ->maxValue(99999999999999)
                ->rule('regex:/^\d{1,14}(\.\d{1,4})?$/')
                ->helperText(__('pricing::prices.hints.min_quantity')),
            MoneyInput::make('amount')
                ->label(__('pricing::prices.fields.price'))
                ->required()
                ->currency($currency),
            MoneyInput::make('compare_at_amount')
                ->label(__('pricing::prices.fields.compare_at'))
                ->currency($currency)
                ->helperText(__('pricing::prices.hints.compare_at')),
        ]);

        $fields[] = Grid::make(['default' => 1, 'md' => 2])->schema([
            DateTimePicker::make('valid_from')->label(__('pricing::prices.fields.valid_from'))->native(false),
            DateTimePicker::make('valid_to')->label(__('pricing::prices.fields.valid_to'))->native(false)->after('valid_from')
                ->helperText(__('pricing::prices.hints.valid_to')),
        ]);

        return $fields;
    }

    /**
     * Currency of the price list selected in a form (null until one is chosen).
     */
    public static function listCurrency(Get $get): ?string
    {
        $id = $get('price_list_id');

        return $id === null || $id === '' ? null : PriceList::query()->whereKey((int) $id)->value('currency');
    }
}
