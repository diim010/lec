<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Controllers\Admin;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Inventory\Application\Actions\AssignChannelWarehouses;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Which warehouses serve a sales channel, best first. The channel is referenced by id only; its existence is
 * checked against the Localization table.
 */
final class ChannelWarehouseController
{
    public function show(int $channelId): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);
        $this->assertChannel($channelId);

        return response()->json(['data' => $this->assignments($channelId)]);
    }

    public function update(Request $request, int $channelId): JsonResponse
    {
        // Assignments are a collection-level edit with no record to authorise against: check the ability directly.
        $user = $request->user();
        throw_unless($user !== null && ResourcePolicy::check($user, 'inventory.warehouses.update') && ResourcePolicy::check($user, 'inventory.warehouses.view'), AuthorizationException::class);
        $this->assertChannel($channelId);

        $data = $request->validate([
            'warehouses' => ['present', 'array', 'max:100'],
            'warehouses.*.warehouse' => ['required', 'string', 'size:26', 'distinct', Rule::exists('inv_warehouses', 'public_id')->whereNull('deleted_at')],
            'warehouses.*.priority' => ['sometimes', 'integer', 'between:0,32767'],
        ]);

        $ids = Warehouse::query()->whereIn('public_id', array_column($data['warehouses'], 'warehouse'))->pluck('id', 'public_id');
        $assignments = [];
        foreach ($data['warehouses'] as $row) {
            $assignments[(int) $ids[$row['warehouse']]] = (int) ($row['priority'] ?? 100);
        }

        AssignChannelWarehouses::make()->handle($channelId, $assignments);

        return response()->json(['data' => $this->assignments($channelId)]);
    }

    private function assertChannel(int $channelId): void
    {
        abort_unless(DB::table('loc_channels')->where('id', $channelId)->whereNull('deleted_at')->exists(), 404);
    }

    /**
     * @return list<array{warehouse: string, code: string, priority: int}>
     */
    private function assignments(int $channelId): array
    {
        return DB::table('inv_channel_warehouses as cw')
            ->join('inv_warehouses as w', 'w.id', '=', 'cw.warehouse_id')
            ->where('cw.channel_id', $channelId)
            ->whereNull('w.deleted_at')
            ->orderBy('cw.priority')->orderBy('w.id')
            ->get(['w.public_id', 'w.code', 'cw.priority'])
            ->map(fn (object $row): array => ['warehouse' => $row->public_id, 'code' => $row->code, 'priority' => (int) $row->priority])
            ->all();
    }
}
