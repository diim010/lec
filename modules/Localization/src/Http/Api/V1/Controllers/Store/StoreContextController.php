<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Store;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Core\Domain\Context\ContextResolver;
use Modules\Localization\Application\Data\ChannelData;
use Modules\Localization\Domain\Contracts\ChannelDirectory;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Domain\Models\Locale;
use Modules\Localization\Http\Api\V1\Resources\CountryResource;
use Modules\Localization\Http\Api\V1\Resources\CurrencyResource;

/**
 * Public storefront endpoints (no auth). Context comes from the commerce.context middleware.
 */
final class StoreContextController
{
    public function __construct(
        private readonly ContextResolver $context,
        private readonly ChannelDirectory $channels,
    ) {}

    public function context(): JsonResponse
    {
        $ctx = $this->context->current();
        $channel = $ctx->channelId ? $this->channels->find($ctx->channelId) : $this->channels->default();

        return response()->json(['data' => [
            'channel' => ['code' => $channel?->code, 'name' => $channel?->name, 'type' => $channel?->type->value],
            'locale' => $ctx->locale,
            'currency' => $ctx->currency,
            'prices_include_tax' => $ctx->pricesIncludeTax,
            'available_locales' => Locale::query()->whereIn('code', $channel->locales ?? [])->orderBy('sort')->get(['code', 'native_name'])
                ->map(fn (Locale $l): array => ['code' => $l->code, 'name' => $l->native_name]),
            'available_currencies' => $channel->currencies ?? [],
            'countries' => $channel->countryCodes ?? [],
        ]]);
    }

    public function currencies(): AnonymousResourceCollection
    {
        $channel = $this->channelData();

        return CurrencyResource::collection(Currency::query()->where('is_active', true)->whereIn('code', $channel->currencies)->orderBy('sort')->get());
    }

    public function countries(): AnonymousResourceCollection
    {
        $channel = $this->channelData();

        $countries = Country::query()
            ->where('is_active', true)
            ->when($channel->countryCodes !== [], fn ($q) => $q->whereIn('code', $channel->countryCodes))
            ->when(request()->query('include') === 'regions', fn ($q) => $q->with('regions'))
            ->orderBy('code')
            ->get();

        return CountryResource::collection($countries);
    }

    private function channelData(): ChannelData
    {
        $id = $this->context->current()->channelId;

        return ($id ? $this->channels->find($id) : null) ?? $this->channels->default();
    }
}
