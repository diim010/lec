<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\ExchangeRates\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Application\Actions\FetchExchangeRates;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Contracts\ExchangeRateProvider;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Filament\Resources\ExchangeRates\ExchangeRateResource;

final class ManageExchangeRates extends ManageRecords
{
    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('convert')
                ->label(__('localization::rates.converter'))
                ->icon(Heroicon::OutlinedCalculator)
                ->color('gray')
                ->modalWidth('lg')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('localization::rates.close'))
                ->schema([
                    TextInput::make('amount')->label(__('localization::rates.amount'))->numeric()->default('100')->live(debounce: 400),
                    Select::make('from')->options(fn () => app(CurrencyProvider::class)->activeOptions())->default('USD')->live(),
                    Select::make('to')->options(fn () => app(CurrencyProvider::class)->activeOptions())->default(fn () => app(CurrencyProvider::class)->base())->live(),
                    Text::make(fn (Get $get): string => self::conversionPreview($get('amount'), $get('from'), $get('to')))->weight(FontWeight::Bold),
                ]),
            ActionGroup::make([
                Action::make('fetch_cbr')->label(__('localization::rates.fetch', ['source' => 'ЦБ РФ']))->action(fn () => $this->fetch('cbr')),
                Action::make('fetch_ecb')->label(__('localization::rates.fetch', ['source' => 'ECB']))->action(fn () => $this->fetch('ecb')),
            ])
                ->label(__('localization::rates.fetch_now'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->button()
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('create', ExchangeRate::class) ?? false),
            CreateAction::make()
                ->label(__('localization::rates.manual'))
                ->modalWidth('2xl')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'source' => 'manual', 'created_by' => auth()->id()]),
        ];
    }

    private function fetch(string $source): void
    {
        $provider = collect(app()->tagged('localization.rate_providers'))->first(fn (ExchangeRateProvider $p): bool => $p->source() === $source);

        try {
            $count = FetchExchangeRates::make()->handle($provider);
            Notification::make()->title(__('localization::rates.fetched', ['count' => $count, 'source' => $source]))->success()->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title(__('localization::rates.fetch_failed', ['source' => $source]))->body($e->getMessage())->danger()->send();
        }
    }

    private static function conversionPreview(mixed $amount, ?string $from, ?string $to): string
    {
        if (! is_numeric($amount) || ! $from || ! $to) {
            return '—';
        }

        try {
            $result = app(CurrencyConverter::class)->convert(Money::of((string) $amount, $from), $to);

            return Money::of((string) $amount, $from)->format().' = '.$result->money->format()
                ."\n".__('localization::rates.via', ['rate' => $result->rate->rate, 'source' => $result->rate->source]);
        } catch (ExchangeRateNotFound) {
            return __('localization::rates.no_rate', ['from' => $from, 'to' => $to]);
        }
    }
}
