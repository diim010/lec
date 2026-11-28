@php
    $partnerType = $this->partnerType();
@endphp

<x-filament-panels::page>
    <div class="grid gap-4">
        <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                {{ __('identity::panels.dashboard_account') }}
            </h2>

            <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('identity::panels.fields.name') }}
                    </dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">
                        {{ auth()->user()?->name }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('identity::panels.fields.email') }}
                    </dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">
                        {{ auth()->user()?->email }}
                    </dd>
                </div>

                <div class="sm:col-span-2">
                    <dt class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('identity::panels.dashboard_type') }}
                    </dt>
                    <dd class="mt-2">
                        @if ($partnerType !== null)
                            <x-filament::badge :color="$partnerType->getColor()" :icon="$partnerType->getIcon()">
                                {{ $partnerType->getLabel() }}
                            </x-filament::badge>
                        @else
                            <span class="text-sm text-gray-500 dark:text-gray-400">—</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('identity::panels.dashboard_help') }}
        </p>
    </div>
</x-filament-panels::page>
