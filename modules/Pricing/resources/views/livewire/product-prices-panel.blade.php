<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($this->coverage() as $row)
            <x-filament::badge
                :color="$row['priced'] >= $row['total'] && $row['total'] > 0 ? 'success' : ($row['priced'] > 0 ? 'warning' : 'gray')"
                :tooltip="$row['auto'] ? __('pricing::product_tab.auto_hint') : null"
            >
                {{ $row['code'] }} · {{ $row['currency'] }} · {{ $row['priced'] }}/{{ $row['total'] }}@if ($row['auto'] && $row['priced'] < $row['total']) · {{ __('pricing::product_tab.auto') }}@endif
            </x-filament::badge>
        @endforeach
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('pricing::product_tab.help') }}</p>

    {{ $this->table }}
</div>
