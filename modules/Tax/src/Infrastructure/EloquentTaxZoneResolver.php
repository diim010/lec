<?php

declare(strict_types=1);

namespace Modules\Tax\Infrastructure;

use Modules\Core\Domain\Address\Address;
use Modules\Tax\Application\Data\TaxZoneData;
use Modules\Tax\Domain\Contracts\TaxZoneResolver;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Domain\Models\TaxZoneMember;
use Modules\Tax\Domain\ValueObjects\PostcodePattern;

/**
 * Specificity of a matching member: country 1, + region 2, + postcode pattern 4.
 * A zone scores as its best member; ties are broken by zone priority (higher first), then id.
 */
final class EloquentTaxZoneResolver implements TaxZoneResolver
{
    public function resolve(Address $address): array
    {
        $zones = TaxZone::query()
            ->where('is_active', true)
            ->whereHas('members', fn ($q) => $q->where('country_code', $address->countryCode))
            ->with(['members' => fn ($q) => $q->where('country_code', $address->countryCode)])
            ->get();

        $matches = [];

        foreach ($zones as $zone) {
            $best = 0;

            foreach ($zone->members as $member) {
                $best = max($best, $this->specificity($member, $address));
            }

            if ($best > 0) {
                $matches[] = new TaxZoneData(
                    id: $zone->id,
                    code: $zone->code,
                    name: (string) $zone->getTranslation('name', app()->getLocale()),
                    priority: $zone->priority,
                    specificity: $best,
                );
            }
        }

        usort($matches, fn (TaxZoneData $a, TaxZoneData $b): int => [$b->specificity, $b->priority, $a->id] <=> [$a->specificity, $a->priority, $b->id]);

        return $matches;
    }

    private function specificity(TaxZoneMember $member, Address $address): int
    {
        $score = 1;

        if (filled($member->region_code)) {
            if (strcasecmp((string) $member->region_code, (string) $address->regionCode) !== 0) {
                return 0;
            }
            $score += 2;
        }

        if (filled($member->postcode_pattern)) {
            if ($address->postcode === null || ! PostcodePattern::matches((string) $member->postcode_pattern, $address->postcode)) {
                return 0;
            }
            $score += 4;
        }

        return $score;
    }
}
