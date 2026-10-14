<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;

#[Fillable(['base_currency', 'quote_currency', 'rate', 'source', 'valid_from', 'fetched_at', 'created_by'])]
final class ExchangeRate extends Model
{
    use HasPublicId;

    protected $table = 'loc_exchange_rates';

    public const MIN_RATE = '0.000001';

    public const MAX_RATE = '1000000000';

    protected static function booted(): void
    {
        self::saving(function (self $rate): void {
            if (bccomp((string) $rate->rate, self::MIN_RATE, 8) < 0 || bccomp((string) $rate->rate, self::MAX_RATE, 8) > 0) {
                throw new DomainRuleViolation(__('localization::rates.errors.out_of_bounds'), 'rate_out_of_bounds', 422);
            }
        });

        self::updating(function (self $rate): void {
            // Feed rows are history; only manual corrections are allowed.
            if ($rate->getOriginal('source') !== 'manual') {
                throw new DomainRuleViolation(__('localization::rates.errors.immutable'), 'rate_immutable', 409);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rate' => 'decimal:8', 'valid_from' => 'datetime', 'fetched_at' => 'datetime'];
    }

    public function toSnapshot(): ExchangeRateSnapshot
    {
        return new ExchangeRateSnapshot(
            $this->base_currency,
            $this->quote_currency,
            rtrim(rtrim((string) $this->rate, '0'), '.'),
            $this->source,
            $this->valid_from->toDateTimeImmutable(),
        );
    }
}
