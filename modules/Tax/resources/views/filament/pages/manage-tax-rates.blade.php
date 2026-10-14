@php
    use Modules\Tax\Domain\Enums\TaxClassKind;

    $matrix = $this->matrix();
    $format = fn (string $rate): string => rtrim(rtrim($rate, '0'), '.') ?: '0';
@endphp

<x-filament-panels::page>
    <style>
        .tax-matrix-scroll { overflow-x: auto; }
        .tax-matrix { border-collapse: separate; border-spacing: 0; width: 100%; min-width: 40rem; font-size: 0.875rem; }
        .tax-matrix th, .tax-matrix td { padding: 0.5rem 0.75rem; text-align: center; vertical-align: middle; border-bottom: 1px solid var(--gray-200); }
        .tax-matrix thead th { font-weight: 600; background: var(--gray-50); white-space: nowrap; }
        .tax-matrix tbody tr:last-child td, .tax-matrix tbody tr:last-child th { border-bottom: 0; }
        .tax-matrix .tax-zone { text-align: start; position: sticky; inset-inline-start: 0; background: inherit; min-width: 12rem; font-weight: 500; }
        .tax-matrix tbody th { background: #fff; font-weight: 400; }
        .tax-zone small { display: block; color: var(--gray-500); font-weight: 400; }
        .tax-zone-members { display: flex; flex-wrap: wrap; gap: 0.25rem; margin-top: 0.25rem; }
        .tax-cell { display: inline-flex; align-items: center; gap: 0.375rem; padding: 0.25rem 0.625rem; border-radius: 0.5rem; border: 1px solid transparent; cursor: pointer; transition: background-color 0.15s, border-color 0.15s; }
        .tax-cell:hover { background: var(--primary-50); border-color: var(--primary-300); }
        .tax-cell-rate { font-variant-numeric: tabular-nums; font-weight: 600; }
        .tax-cell-empty { color: var(--gray-400); }
        .tax-cell-stack { display: flex; flex-direction: column; align-items: center; gap: 0.125rem; }
        .tax-upcoming { color: var(--warning-600); display: inline-flex; vertical-align: middle; }
        .tax-toolbar { display: flex; flex-wrap: wrap; gap: 1rem; align-items: end; }
        .tax-toolbar label { display: block; font-size: 0.8125rem; font-weight: 500; margin-bottom: 0.25rem; }
        .tax-history { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.375rem; font-size: 0.8125rem; }
        .tax-history li { display: flex; gap: 0.75rem; align-items: baseline; }
        .tax-history span, .tax-history-empty { color: var(--gray-500); }
        .dark .tax-matrix th, .dark .tax-matrix td { border-color: rgb(255 255 255 / 0.1); }
        .dark .tax-matrix thead th { background: rgb(255 255 255 / 0.05); }
        .dark .tax-matrix tbody th { background: transparent; }
        .dark .tax-cell:hover { background: rgb(255 255 255 / 0.06); border-color: rgb(255 255 255 / 0.2); }
        .dark .tax-zone small, .dark .tax-history span, .dark .tax-history-empty { color: var(--gray-400); }
    </style>

    <div class="tax-toolbar">
        <div>
            <label for="tax-as-of">{{ __('tax::rates.as_of') }}</label>
            <x-filament::input.wrapper>
                <x-filament::input id="tax-as-of" type="date" wire:model.live="asOf" />
            </x-filament::input.wrapper>
        </div>
        <div>
            <label for="tax-search">{{ __('tax::rates.search_zone') }}</label>
            <x-filament::input.wrapper>
                <x-filament::input id="tax-search" type="search" wire:model.live.debounce.400ms="search" placeholder="RU, DE…" />
            </x-filament::input.wrapper>
        </div>
    </div>

    @if ($matrix['zones'] === [] || $matrix['classes'] === [])
        <x-filament::empty-state
            icon="heroicon-o-table-cells"
            :heading="__('tax::rates.empty.heading')"
            :description="__('tax::rates.empty.description')"
        />
    @else
        <x-filament::section :contained="false" compact>
            <div class="tax-matrix-scroll">
                <table class="tax-matrix">
                    <thead>
                        <tr>
                            <th class="tax-zone">{{ __('tax::rates.zone') }}</th>
                            @foreach ($matrix['classes'] as $class)
                                <th>
                                    {{ $class['name'] }}
                                    <small style="display:block;font-weight:400">
                                        <x-filament::badge size="xs" :color="TaxClassKind::from($class['kind'])->getColor()">{{ TaxClassKind::from($class['kind'])->getLabel() }}</x-filament::badge>
                                    </small>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($matrix['zones'] as $zone)
                            <tr wire:key="zone-{{ $zone['id'] }}">
                                <th scope="row" class="tax-zone">
                                    {{ $zone['name'] }}
                                    <small>{{ $zone['code'] }}</small>
                                    @php($members = array_values(array_filter($zone['members'], fn (string $member): bool => $member !== $zone['code'])))
                                    @if ($members !== [])
                                        <span class="tax-zone-members">
                                            @foreach (array_slice($members, 0, 6) as $member)
                                                <x-filament::badge size="xs" color="gray">{{ $member }}</x-filament::badge>
                                            @endforeach
                                        </span>
                                    @endif
                                </th>
                                @foreach ($matrix['classes'] as $class)
                                    @php($cell = $zone['cells'][$class['id']])
                                    <td wire:key="cell-{{ $zone['id'] }}-{{ $class['id'] }}">
                                        <div class="tax-cell-stack">
                                            @forelse ($cell['current'] as $rate)
                                                <button
                                                    type="button"
                                                    class="tax-cell"
                                                    wire:click="mountAction('editRate', { zone: {{ $zone['id'] }}, class: {{ $class['id'] }}, rate: {{ $rate['id'] }} })"
                                                    title="{{ $rate['code'] }} · {{ $rate['valid_from'] }} → {{ $rate['valid_to'] ?? '∞' }}"
                                                >
                                                    <span class="tax-cell-rate">{{ $format($rate['rate']) }} %</span>
                                                    @if ($rate['is_compound'])
                                                        <x-filament::badge size="xs" color="warning">{{ __('tax::rates.compound_short') }}</x-filament::badge>
                                                    @endif
                                                    @if ($rate['priority'] > 0)
                                                        <x-filament::badge size="xs" color="gray">P{{ $rate['priority'] }}</x-filament::badge>
                                                    @endif
                                                </button>
                                            @empty
                                                <button
                                                    type="button"
                                                    class="tax-cell tax-cell-empty"
                                                    wire:click="mountAction('editRate', { zone: {{ $zone['id'] }}, class: {{ $class['id'] }} })"
                                                    title="{{ __('tax::rates.set_rate') }}"
                                                >—</button>
                                            @endforelse

                                            @if ($cell['upcoming'])
                                                <span
                                                    class="tax-upcoming"
                                                    title="{{ __('tax::rates.upcoming', ['date' => $cell['upcoming']['valid_from'], 'rate' => $format($cell['upcoming']['rate'])]) }}"
                                                >
                                                    <x-filament::icon icon="heroicon-o-calendar-days" class="h-4 w-4" style="width:1rem;height:1rem" />
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
