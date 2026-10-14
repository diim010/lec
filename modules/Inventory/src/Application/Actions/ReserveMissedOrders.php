<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Inventory\Application\Listeners\ReserveStockForOrder;
use Throwable;

/**
 * Safety net for in-process delivery (ADR-0007 addendum): finds `sales.order.placed` outbox messages this
 * consumer has no inbox row for and runs them through the normal, idempotent consumer.
 */
final class ReserveMissedOrders extends Action
{
    public function __construct(private readonly ReserveStockForOrder $consumer) {}

    /**
     * @param  int  $graceMinutes  messages younger than this are still being delivered the normal way
     * @return int number of orders reserved now
     */
    public function handle(int $graceMinutes = 2, int $limit = 100): int
    {
        $messages = DB::table('core_outbox_messages as m')
            ->leftJoin('core_inbox as i', fn ($join) => $join->on('i.message_id', '=', 'm.message_id')->where('i.consumer', '=', ReserveStockForOrder::CONSUMER))
            ->where('m.name', ReserveStockForOrder::EVENT)
            ->whereNull('i.message_id')
            ->where('m.occurred_at', '<=', now()->subMinutes($graceMinutes))
            ->orderBy('m.id')
            ->limit($limit)
            ->get(['m.message_id', 'm.payload']);

        $processed = 0;

        foreach ($messages as $message) {
            try {
                /** @var array{data?: array<string, mixed>} $envelope */
                $envelope = is_string($message->payload) ? json_decode($message->payload, true, flags: JSON_THROW_ON_ERROR) : (array) $message->payload;

                if ($this->consumer->consume((string) $message->message_id, (array) ($envelope['data'] ?? []))) {
                    $processed++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $processed;
    }
}
