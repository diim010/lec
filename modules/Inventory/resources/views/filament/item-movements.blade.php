@php
    use Modules\Inventory\Domain\ValueObjects\Quantity;
    use Modules\Inventory\Filament\Support\StockLookups;
@endphp

<div class="fi-inventory-movements">
    @if ($movements->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('inventory::stock.movements_panel.empty') }}</p>
    @else
        <table class="w-full text-sm">
            <thead>
                <tr class="text-start text-gray-500 dark:text-gray-400">
                    <th class="py-2 pe-3 text-start font-medium">{{ __('inventory::movements.fields.occurred_at') }}</th>
                    <th class="py-2 pe-3 text-start font-medium">{{ __('inventory::movements.fields.type') }}</th>
                    <th class="py-2 pe-3 text-end font-medium">{{ __('inventory::movements.fields.quantity') }}</th>
                    <th class="py-2 pe-3 text-end font-medium">{{ __('inventory::movements.fields.balance_after') }}</th>
                    <th class="py-2 text-start font-medium">{{ __('inventory::movements.fields.author') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($movements as $movement)
                    <tr class="border-t border-gray-100 dark:border-white/10">
                        <td class="py-2 pe-3 whitespace-nowrap">{{ $movement->occurred_at->isoFormat('L LT') }}</td>
                        <td class="py-2 pe-3">
                            {{ $movement->type->getLabel() }}
                            @if ($movement->reason)
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $movement->reason }}</div>
                            @endif
                        </td>
                        <td @class(['py-2 pe-3 text-end font-semibold', 'text-danger-600' => Quantity::isNegative((string) $movement->quantity), 'text-success-600' => Quantity::isPositive((string) $movement->quantity)])>
                            {{ (Quantity::isPositive((string) $movement->quantity) ? '+' : '').Quantity::format((string) $movement->quantity) }}
                        </td>
                        <td class="py-2 pe-3 text-end">{{ Quantity::format((string) $movement->balance_after) }}</td>
                        <td class="py-2">{{ $movement->created_by === null ? __('inventory::movements.system') : (StockLookups::userName($movement->created_by) ?: '#'.$movement->created_by) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
