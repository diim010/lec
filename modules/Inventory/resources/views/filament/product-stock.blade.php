@php
    use Modules\Inventory\Domain\ValueObjects\Quantity;
@endphp

<div class="fi-inventory-product-stock space-y-6">
    @if (! $saved)
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('inventory::product_tab.save_first') }}</p>
    @elseif ($rows === [])
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('inventory::product_tab.no_variants') }}</p>
    @else
        @foreach ($rows as $row)
            <div class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <div>
                        <span class="font-mono font-semibold">{{ $row['sku'] }}</span>
                        @unless ($row['active'])
                            <span class="ms-2 text-xs text-gray-500">{{ __('inventory::product_tab.inactive') }}</span>
                        @endunless
                    </div>
                    <a href="{{ $row['url'] }}" class="text-sm text-primary-600 underline dark:text-primary-400">{{ __('inventory::product_tab.open_stock') }}</a>
                </div>

                @if ($row['items'] === [])
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('inventory::product_tab.no_stock') }}</p>
                @else
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-gray-500 dark:text-gray-400">
                                <th class="py-1 pe-3 text-start font-medium">{{ __('inventory::stock.fields.warehouse') }}</th>
                                <th class="py-1 pe-3 text-end font-medium">{{ __('inventory::stock.fields.on_hand') }}</th>
                                <th class="py-1 pe-3 text-end font-medium">{{ __('inventory::stock.fields.reserved') }}</th>
                                <th class="py-1 text-end font-medium">{{ __('inventory::stock.fields.available') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($row['items'] as $item)
                                <tr class="border-t border-gray-100 dark:border-white/10">
                                    <td class="py-1 pe-3">{{ $item->warehouse->code }}</td>
                                    <td class="py-1 pe-3 text-end">{{ Quantity::format($item->on_hand) }}</td>
                                    <td class="py-1 pe-3 text-end">{{ Quantity::format($item->reserved) }}</td>
                                    <td @class(['py-1 text-end font-semibold', 'text-danger-600' => Quantity::compare((string) $item->available, '0') <= 0, 'text-warning-600' => $item->isLowStock() && Quantity::compare((string) $item->available, '0') > 0])>
                                        {{ Quantity::format($item->available) }}
                                        @if ($item->isLowStock())
                                            <span class="text-xs font-normal">· {{ __('inventory::product_tab.low') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            <tr class="border-t border-gray-200 font-semibold dark:border-white/20">
                                <td class="py-1 pe-3">{{ __('inventory::product_tab.total') }}</td>
                                <td class="py-1 pe-3 text-end">{{ Quantity::format($row['on_hand']) }}</td>
                                <td class="py-1 pe-3 text-end">{{ Quantity::format($row['reserved']) }}</td>
                                <td class="py-1 text-end">{{ Quantity::format($row['available']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach
    @endif
</div>
