<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\SocialPromotion\Application\Actions\CalculateReachSummaryAction;
use Modules\SocialPromotion\Application\Actions\IngestReachSnapshotAction;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;

final class MetricsController
{
    public function ingestReachSnapshot(Request $request, IngestReachSnapshotAction $action): JsonResponse
    {
        Gate::authorize('import', ReachSnapshot::class);

        $data = $request->validate([
            'scope_type' => ['required', 'string', Rule::in(['channel', 'post', 'article', 'keyword', 'campaign'])],
            'scope_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'reach' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'impressions' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'clicks' => ['sometimes', 'integer', 'min:0'],
            'engagements' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'source' => ['sometimes', 'string', 'max:32'],
            'source_ref' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $snapshot = $action->handle($data);

        return response()->json([
            'data' => [
                'scope_type' => $snapshot->scope_type,
                'scope_id' => $snapshot->scope_id,
                'date' => $snapshot->date?->toDateString(),
                'reach' => $snapshot->reach,
                'impressions' => $snapshot->impressions,
                'clicks' => $snapshot->clicks,
                'engagements' => $snapshot->engagements,
                'source' => $snapshot->source,
                'source_ref' => $snapshot->source_ref,
            ],
        ], 201);
    }

    public function reachSummary(Request $request, CalculateReachSummaryAction $action): JsonResponse
    {
        Gate::authorize('viewAny', ReachSnapshot::class);

        $data = $request->validate([
            'scope_type' => ['required', 'string', Rule::in(['channel', 'post', 'article', 'keyword', 'campaign'])],
            'scope_id' => ['required', 'integer', 'min:1'],
            'period_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ]);

        $summary = $action->handle(
            (string) $data['scope_type'],
            (int) $data['scope_id'],
            (int) ($data['period_days'] ?? 30),
        );

        return response()->json(['data' => $summary->toArray()]);
    }
}
