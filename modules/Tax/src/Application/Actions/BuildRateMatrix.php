<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Core\Application\Action;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxZone;

/**
 * Zone x class grid of rates for an "as of" date (admin matrix page and GET /admin/tax/matrix).
 *
 * @phpstan-type RateRow array{id: int, public_id: string, code: string, rate: string, is_compound: bool, priority: int, valid_from: string, valid_to: ?string}
 * @phpstan-type Cell array{current: list<RateRow>, upcoming: ?RateRow, history: list<RateRow>}
 */
final class BuildRateMatrix extends Action
{
    /**
     * @return array{
     *     as_of: string,
     *     classes: list<array{id: int, public_id: string, code: string, name: string, kind: string}>,
     *     zones: list<array{id: int, public_id: string, code: string, name: string, members: list<string>, cells: array<int, Cell>}>
     * }
     */
    public function handle(CarbonImmutable $asOf, ?string $search = null): array
    {
        $day = $asOf->toDateString();
        $locale = app()->getLocale();

        $classes = TaxClass::query()->where('is_active', true)->orderBy('is_default', 'desc')->orderBy('code')->get();

        $zones = TaxZone::query()
            ->with('members')
            ->where('is_active', true)
            ->when($search, fn ($q, string $term) => $q->where(fn ($w) => $w->where('code', 'ilike', "%{$term}%")->orWhereRaw('name::text ILIKE ?', ["%{$term}%"])))
            ->orderByDesc('priority')
            ->orderBy('code')
            ->get();

        $rates = TaxRate::query()
            ->whereIn('zone_id', $zones->modelKeys())
            ->orderBy('priority')
            ->orderBy('valid_from')
            ->get()
            ->groupBy(fn (TaxRate $r): string => $r->zone_id.':'.$r->class_id);

        return [
            'as_of' => $day,
            'classes' => $classes->map(fn (TaxClass $c): array => [
                'id' => $c->id, 'public_id' => $c->public_id, 'code' => $c->code,
                'name' => (string) $c->getTranslation('name', $locale), 'kind' => $c->kind->value,
            ])->all(),
            'zones' => $zones->map(function (TaxZone $zone) use ($classes, $rates, $day, $locale): array {
                $cells = [];

                foreach ($classes as $class) {
                    $cells[$class->id] = $this->cell($rates->get($zone->id.':'.$class->id, collect()), $day);
                }

                return [
                    'id' => $zone->id, 'public_id' => $zone->public_id, 'code' => $zone->code,
                    'name' => (string) $zone->getTranslation('name', $locale),
                    'members' => $zone->members->map->label()->all(),
                    'cells' => $cells,
                ];
            })->all(),
        ];
    }

    /**
     * @param  Collection<int, TaxRate>  $rates
     * @return Cell
     */
    private function cell($rates, string $day): array
    {
        $rows = $rates->map(fn (TaxRate $r): array => $this->row($r))->values();

        $current = $rows->filter(fn (array $r): bool => $r['valid_from'] <= $day && ($r['valid_to'] === null || $r['valid_to'] > $day));
        $upcoming = $rows->filter(fn (array $r): bool => $r['valid_from'] > $day)->sortBy('valid_from')->first();

        return [
            'current' => $current->values()->all(),
            'upcoming' => $upcoming,
            'history' => $rows->sortByDesc('valid_from')->values()->all(),
        ];
    }

    /**
     * @return RateRow
     */
    private function row(TaxRate $rate): array
    {
        return [
            'id' => $rate->id,
            'public_id' => $rate->public_id,
            'code' => $rate->code,
            'rate' => (string) $rate->rate,
            'is_compound' => $rate->is_compound,
            'priority' => $rate->priority,
            'valid_from' => $rate->valid_from->toDateString(),
            'valid_to' => $rate->valid_to?->toDateString(),
        ];
    }
}
