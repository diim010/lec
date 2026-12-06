<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Support;

use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Application\Actions\SavePrice;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Infrastructure\VariantLookup;

/**
 * Columns of a price grid (price list relation manager and product tab). The price and compare-at
 * cells are inline editable in major units; every edit re-checks the policy server-side and goes
 * through SavePrice, so tiers, currency and overlap rules hold exactly like in the API.
 *
 * The table query must eager-load `priceList`.
 */
final class PriceColumns
{
    /**
     * @return list<Column>
     */
    public static function make(bool $withList = false): array
    {
        $columns = [
            TextColumn::make('variant_sku')
                ->label(__('pricing::prices.fields.sku'))
                ->state(fn (Price $record): ?string => app(VariantLookup::class)->find($record->variant_id)?->sku)
                ->fontFamily(FontFamily::Mono)
                ->weight('medium')
                ->copyable()
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereIn(
                    'variant_id',
                    DB::table('catalog_product_variants')->select('id')->whereRaw('upper(sku) like ?', ['%'.addcslashes(mb_strtoupper($search), '\\%_').'%']),
                )),
            TextColumn::make('variant_name')
                ->label(__('pricing::prices.fields.variant'))
                ->state(function (Price $record): string {
                    $variant = app(VariantLookup::class)->find($record->variant_id);

                    return PricingLookups::label($variant === null ? [] : $variant->name, '');
                })
                ->limit(40)
                ->toggleable(isToggledHiddenByDefault: ! $withList),
        ];

        if ($withList) {
            $columns[] = TextColumn::make('priceList.code')->label(__('pricing::prices.fields.price_list'))->fontFamily(FontFamily::Mono)->badge()->color('gray');
        }

        return [
            ...$columns,
            TextColumn::make('min_quantity')
                ->label(__('pricing::prices.fields.min_quantity'))
                ->formatStateUsing(fn (mixed $state): string => '≥ '.rtrim(rtrim((string) $state, '0'), '.'))
                ->badge()
                ->color(fn (Price $record): string => bccomp((string) $record->min_quantity, '1', 4) > 0 ? 'info' : 'gray')
                ->sortable(),
            self::moneyInput('price_input', 'price', __('pricing::prices.fields.price'), required: true),
            self::moneyInput('compare_at_input', 'compare_at', __('pricing::prices.fields.compare_at'), required: false),
            TextColumn::make('validity')
                ->label(__('pricing::prices.fields.validity'))
                ->state(fn (Price $record): string => $record->valid_from === null && $record->valid_to === null
                    ? __('pricing::prices.always')
                    : ($record->valid_from?->format('d.m.Y H:i') ?? '…').' → '.($record->valid_to?->format('d.m.Y H:i') ?? '…'))
                ->color(fn (Price $record): ?string => $record->valid_to !== null && $record->valid_to->isPast() ? 'danger' : ($record->valid_from?->isFuture() ? 'warning' : null))
                ->toggleable(),
        ];
    }

    private static function moneyInput(string $name, string $attribute, string $label, bool $required): TextInputColumn
    {
        return TextInputColumn::make($name)
            ->label($label)
            ->extraInputAttributes(['inputmode' => 'decimal', 'style' => 'text-align:end;min-width:7rem'])
            ->suffix(fn (Price $record): string => $record->currency)
            ->getStateUsing(fn (Price $record): ?string => $record->{$attribute}?->decimal())
            ->rules([$required ? 'required' : 'nullable', 'regex:/^\d{1,13}([.,]\d{1,4})?$/'])
            ->disabled(fn (Price $record): bool => ! Gate::allows('update', $record))
            ->updateStateUsing(function (Price $record, ?string $state) use ($attribute): ?string {
                Gate::authorize('update', $record);

                try {
                    $minor = $state === null ? null : Money::of(str_replace(',', '.', $state), $record->currency, app(CurrencyProvider::class)->decimals($record->currency))->minor;
                    SavePrice::make()->handle($record->priceList, $record, [$attribute === 'price' ? 'amount' : 'compare_at_amount' => $minor]);
                } catch (DomainRuleViolation $violation) {
                    Notification::make()->danger()->title($violation->getMessage())->send();
                }

                return $record->refresh()->{$attribute}?->decimal();
            });
    }
}
