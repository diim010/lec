<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Controllers\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Tax\Application\Actions\BuildRateMatrix;
use Modules\Tax\Domain\Contracts\TaxCalculator;
use Modules\Tax\Domain\Contracts\TaxIdValidator;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Http\Api\V1\Requests\CalculateTaxRequest;

/**
 * Read-only helpers next to the CRUD endpoints: calculation sandbox, rate matrix, tax id check.
 * All of them require `tax.rates.view`; `customer.customer_id` / `customer.company_id` in the sandbox also need `tax.rules.view`.
 */
final class TaxToolsController
{
    public function calculate(CalculateTaxRequest $request, TaxCalculator $calculator): JsonResponse
    {
        Gate::authorize('viewAny', TaxRate::class);

        if ($request->filled('customer.customer_id') || $request->filled('customer.company_id')) {
            // These ids select exemption certificates; probing them needs the rules permission as well.
            Gate::authorize('viewAny', TaxRule::class);
        }

        $document = $request->toDocument();
        $context = new CommerceContext(
            locale: app()->getLocale(),
            currency: $document->currency,
            channelId: $request->filled('channel_id') ? $request->integer('channel_id') : null,
            pricesIncludeTax: $document->priceMode->value === 'inclusive',
        );

        return response()->json(['data' => $calculator->calculate($document, $context)]);
    }

    public function matrix(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TaxRate::class);

        $validated = $request->validate(['at' => ['nullable', 'date_format:Y-m-d']]);
        $asOf = isset($validated['at']) ? CarbonImmutable::parse($validated['at']) : CarbonImmutable::today();

        return response()->json(['data' => BuildRateMatrix::make()->handle($asOf)]);
    }

    public function validateTaxId(Request $request, TaxIdValidator $validator): JsonResponse
    {
        Gate::authorize('viewAny', TaxRate::class);

        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'tax_id' => ['required', 'string', 'max:64'],
        ]);

        return response()->json(['data' => $validator->validate($data['country'], $data['tax_id'])]);
    }
}
