<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\Data\OptionPriceModifier;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Application\Data\PriceRequest;
use Modules\Pricing\Domain\Exceptions\PriceNotFound;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Infrastructure\DefaultPriceResolver;
use Modules\Pricing\Infrastructure\VariantLookup;

/**
 * Price preview ("simulator"): resolves one variant for an arbitrary context and returns the result
 * with the stage-by-stage trace. Needs pricing.prices.view; selecting a customer/company/group
 * context additionally needs pricing.price_lists.view (it reveals which lists those scopes get).
 */
final class PricingToolsController
{
    public function resolve(Request $request, DefaultPriceResolver $resolver, VariantLookup $variants, CurrencyProvider $currencies): JsonResponse
    {
        Gate::authorize('viewAny', Price::class);

        $data = $request->validate([
            'variant_id' => ['required', 'string', 'size:26'],
            'quantity' => ['sometimes', 'regex:/^\d{1,14}(\.\d{1,4})?$/', 'gt:0'],
            'context' => ['required', 'array:currency,channel_id,customer_group_id,customer_id,company_id'],
            'context.currency' => ['required', 'string', 'size:3', Rule::exists('loc_currencies', 'code')],
            'context.channel_id' => ['nullable', 'integer', 'min:1'],
            'context.customer_group_id' => ['nullable', 'integer', 'min:1'],
            'context.customer_id' => ['nullable', 'integer', 'min:1'],
            'context.company_id' => ['nullable', 'integer', 'min:1'],
            'modifiers' => ['sometimes', 'array', 'max:20'],
            'modifiers.*' => ['array:type,amount,percent'],
            'modifiers.*.type' => ['required', Rule::in(['fixed', 'percent'])],
            'modifiers.*.amount' => ['required_if:modifiers.*.type,fixed', 'nullable', 'integer', 'between:-9000000000000000,9000000000000000'],
            'modifiers.*.percent' => ['required_if:modifiers.*.type,percent', 'nullable', 'numeric', 'between:-100,1000'],
            'trace' => ['sometimes', 'boolean'],
        ]);

        $scoped = collect(['customer_group_id', 'customer_id', 'company_id'])->contains(fn (string $key): bool => ! empty($data['context'][$key]));
        if ($scoped) {
            Gate::authorize('viewAny', PriceList::class);
        }

        $variantId = $variants->idsByPublicId([$data['variant_id']])[$data['variant_id']]
            ?? throw new DomainRuleViolation(__('pricing::errors.variant_missing'), 'price-variant-missing', 422);

        $currency = strtoupper($data['context']['currency']);
        $context = new CommerceContext(
            locale: app()->getLocale(),
            currency: $currency,
            channelId: $data['context']['channel_id'] ?? null,
            customerId: $data['context']['customer_id'] ?? null,
            customerGroupId: $data['context']['customer_group_id'] ?? null,
            companyId: $data['context']['company_id'] ?? null,
        );

        $modifiers = array_map(fn (array $m): OptionPriceModifier => $m['type'] === 'fixed'
            ? new OptionPriceModifier('api', 'fixed', PriceModifierType::Fixed, Money::ofMinor((int) $m['amount'], $currency, $currencies->decimals($currency)))
            : new OptionPriceModifier('api', 'percent', PriceModifierType::Percent, null, (string) $m['percent']), $data['modifiers'] ?? []);

        $request_ = new PriceRequest('preview', $variantId, (string) ($data['quantity'] ?? '1'), $modifiers);
        $result = $resolver->priceMany([$request_], $context, (bool) ($data['trace'] ?? true))['preview']
            ?? throw PriceNotFound::forVariant($variantId, $currency);

        return response()->json(['data' => $result]);
    }
}
