<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxZone;

/**
 * Creates or updates a dated rate. Periods of the same zone x class x priority may never overlap
 * (database exclusion constraint; surfaced here as a 409 rule violation).
 *
 * With $closePredecessor a new rate starting in the middle of an existing period ends that period
 * instead of failing — the "rate change from a date" workflow used by the admin matrix.
 */
final class SaveTaxRate extends Action
{
    /**
     * @param  array<string, mixed>  $data  zone_id, class_id, rate, valid_from, valid_to?, is_compound?, priority?, code?, name?, external_code?
     */
    public function handle(?TaxRate $rate, array $data, bool $closePredecessor = false): TaxRate
    {
        $rate ??= new TaxRate;
        $rate->fill($data);

        if ($rate->valid_to !== null && $rate->valid_from !== null && ! $rate->valid_to->greaterThan($rate->valid_from)) {
            throw new DomainRuleViolation(__('tax::rates.invalid_period'), 'tax-rate-invalid-period', 422);
        }

        if (blank($rate->code)) {
            $rate->code = $this->generateCode($rate);
        }

        if (blank($rate->getTranslations('name'))) {
            $rate->setTranslations('name', $this->defaultNames($rate));
        }

        try {
            return DB::transaction(function () use ($rate, $closePredecessor): TaxRate {
                if ($closePredecessor && ! $rate->exists) {
                    $this->closePredecessor($rate);
                }

                $rate->save();

                return $rate;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') {
                throw new DomainRuleViolation(__('tax::rates.overlap'), 'tax-rate-overlap', 409);
            }

            throw $e;
        }
    }

    private function closePredecessor(TaxRate $new): void
    {
        $from = CarbonImmutable::parse($new->valid_from);

        TaxRate::query()
            ->where('zone_id', $new->zone_id)
            ->where('class_id', $new->class_id)
            ->where('priority', $new->priority)
            ->whereDate('valid_from', '<', $from->toDateString())
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>', $from->toDateString()))
            ->update(['valid_to' => $from->toDateString()]);
    }

    private function generateCode(TaxRate $rate): string
    {
        $zone = TaxZone::query()->whereKey($rate->zone_id)->value('code');
        $class = TaxClass::query()->whereKey($rate->class_id)->value('code');
        $value = rtrim(rtrim((string) $rate->rate, '0'), '.');
        $base = Str::upper(Str::slug("{$zone}_{$class}_".str_replace('.', '_', $value), '_'));

        $code = $base;
        if (TaxRate::query()->where('code', $code)->exists()) {
            $code = $base.'_'.CarbonImmutable::parse($rate->valid_from)->format('Ymd');
        }

        while (TaxRate::query()->where('code', $code)->exists()) {
            $code = $base.'_'.Str::upper(Str::random(4));
        }

        return $code;
    }

    /**
     * @return array<string, string>
     */
    private function defaultNames(TaxRate $rate): array
    {
        $value = rtrim(rtrim((string) $rate->rate, '0'), '.');
        $names = [];

        foreach (['ru', 'en'] as $locale) {
            $names[$locale] = __('tax::rates.default_name', ['rate' => $value], $locale);
        }

        return $names;
    }
}
