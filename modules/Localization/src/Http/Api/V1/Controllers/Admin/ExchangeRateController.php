<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Admin;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Http\Api\V1\Resources\ExchangeRateResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<ExchangeRate> */
final class ExchangeRateController extends CrudController
{
    protected string $model = ExchangeRate::class;

    protected string $resource = ExchangeRateResource::class;

    protected bool $cursorPagination = true;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('base', 'base_currency'),
            AllowedFilter::exact('quote', 'quote_currency'),
            AllowedFilter::exact('source'),
            AllowedFilter::callback('valid_from_gte', fn ($q, $v) => $q->where('valid_from', '>=', $v)),
        ];
    }

    protected function sorts(): array
    {
        return ['valid_from'];
    }

    protected function defaultSort(): string
    {
        return '-valid_from';
    }

    protected function rules(?Model $record): array
    {
        return [
            'base' => ['required', 'string', 'size:3', 'exists:loc_currencies,code'],
            'quote' => ['required', 'string', 'size:3', 'different:base', 'exists:loc_currencies,code'],
            'rate' => ['required', 'numeric', 'min:'.ExchangeRate::MIN_RATE, 'max:'.ExchangeRate::MAX_RATE, 'decimal:0,8'],
            'confirm_deviation' => ['sometimes', 'boolean'],
            'valid_from' => ['sometimes', 'date'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if ($record->exists) {
            $record->fill(['rate' => (string) $data['rate']])->save();

            return $record;
        }

        $this->assertPlausible($data['base'], $data['quote'], (string) $data['rate'], (bool) ($data['confirm_deviation'] ?? false));

        $record->fill([
            'base_currency' => $data['base'],
            'quote_currency' => $data['quote'],
            'rate' => (string) $data['rate'],
            'valid_from' => $data['valid_from'] ?? now(),
            'source' => 'manual',
            'created_by' => $request->user()?->getAuthIdentifier(),
        ])->save();

        return $record;
    }

    /**
     * A manual rate deviating more than 50 % from the latest known rate needs "confirm_deviation": a typo
     * would otherwise silently reprice every converted amount.
     */
    private function assertPlausible(string $base, string $quote, string $rate, bool $confirmed): void
    {
        $last = ExchangeRate::query()->where('base_currency', $base)->where('quote_currency', $quote)->orderByDesc('valid_from')->first();

        if ($last === null || $confirmed || bccomp((string) $last->rate, '0', 8) === 0) {
            return;
        }

        $ratio = bcdiv($rate, (string) $last->rate, 6);
        if (bccomp($ratio, '1.5', 6) > 0 || bccomp($ratio, '0.5', 6) < 0) {
            throw new DomainRuleViolation(__('localization::rates.errors.deviation', ['last' => rtrim(rtrim((string) $last->rate, '0'), '.')]), 'rate_deviation', 422);
        }
    }

    /**
     * GET /admin/exchange-rates/convert?amount=19.99&from=USD&to=RUB&at=2026-10-01
     */
    public function convert(Request $request, CurrencyConverter $converter): JsonResponse
    {
        Gate::authorize('viewAny', ExchangeRate::class);

        $data = $request->validate([
            'amount' => ['required', 'numeric'],
            'from' => ['required', 'string', 'size:3'],
            'to' => ['required', 'string', 'size:3'],
            'at' => ['sometimes', 'date'],
        ]);

        $result = $converter->convert(
            Money::of((string) $data['amount'], strtoupper($data['from'])),
            strtoupper($data['to']),
            isset($data['at']) ? new DateTimeImmutable($data['at']) : null,
        );

        return response()->json(['data' => ['amount' => $result->money, 'rate' => $result->rate]]);
    }
}
