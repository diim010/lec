<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Calculation;

use Carbon\CarbonImmutable;
use Modules\Tax\Application\Data\TaxZoneData;
use Modules\Tax\Domain\Models\TaxRate;

/**
 * Rates in force on a date for a set of zones, loaded with a single query.
 */
final class RateBook
{
    /**
     * @param  array<int, array<int, list<EffectiveRate>>>  $rates  zone id => class id => rates by priority
     */
    private function __construct(private readonly array $rates) {}

    /**
     * @param  list<int>  $zoneIds
     */
    public static function load(array $zoneIds, CarbonImmutable $date): self
    {
        $book = [];

        if ($zoneIds !== []) {
            TaxRate::query()
                ->activeAt($date)
                ->whereIn('zone_id', $zoneIds)
                ->orderBy('priority')
                ->orderBy('id')
                ->get()
                ->each(function (TaxRate $rate) use (&$book): void {
                    $value = (string) $rate->rate;
                    $book[$rate->zone_id][$rate->class_id][] = new EffectiveRate(
                        rateId: $rate->id,
                        code: $rate->code,
                        name: $rate->getTranslations('name'),
                        rate: $value,
                        listRate: $value,
                        compound: $rate->is_compound,
                    );
                });
        }

        return new self($book);
    }

    /**
     * Rates of the most specific zone that defines the class.
     *
     * @param  list<TaxZoneData>  $zones  most specific first
     * @return list<EffectiveRate>
     */
    public function ratesFor(array $zones, int $classId): array
    {
        foreach ($zones as $zone) {
            if (isset($this->rates[$zone->id][$classId])) {
                return $this->rates[$zone->id][$classId];
            }
        }

        return [];
    }
}
