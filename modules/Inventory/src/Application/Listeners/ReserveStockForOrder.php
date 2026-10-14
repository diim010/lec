<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Consumer `inventory.reserve_for_order` of `sales.order.placed` (ADR-0007): subscribes by event NAME and parses
 * the payload into its own DTOs, so Inventory never imports Sales. At-least-once safe: the message id is written
 * to core_inbox in the same transaction as the reservation, a second delivery finds the row and does nothing.
 *
 * Payload fields read: order_id, channel_id (nullable), lines[].line_id, lines[].variant_id, lines[].quantity.
 * A shortage is not an error: the reservation service records inventory.reservation.failed for Sales to react to.
 */
final class ReserveStockForOrder
{
    public const CONSUMER = 'inventory.reserve_for_order';

    public const EVENT = 'sales.order.placed';

    public const SOURCE_TYPE = 'sales.order';

    public function __construct(private readonly ReservationService $reservations) {}

    /**
     * @param  array<string, mixed>  $data  the event's `data` object
     * @return bool true when this call processed the message, false for a duplicate or an unusable payload
     */
    public function consume(string $messageId, array $data): bool
    {
        try {
            $request = $this->parse($data);
        } catch (InventoryRuleViolation $e) {
            // Retrying cannot fix a malformed message: record it as handled and leave a trace for operators.
            DB::table('core_inbox')->insertOrIgnore(['consumer' => self::CONSUMER, 'message_id' => $messageId, 'processed_at' => now()]);
            Log::warning('Ignored malformed sales.order.placed payload.', ['message_id' => $messageId, 'reason' => $e->getMessage()]);

            return false;
        }

        return DB::transaction(function () use ($messageId, $request): bool {
            $inserted = DB::table('core_inbox')->insertOrIgnore(['consumer' => self::CONSUMER, 'message_id' => $messageId, 'processed_at' => now()]);

            if ($inserted === 0) {
                return false;
            }

            $this->reservations->reserve($request);

            return true;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InventoryRuleViolation
     */
    private function parse(array $data): ReservationRequest
    {
        $orderId = $data['order_id'] ?? null;
        $channelId = $data['channel_id'] ?? null;
        $lines = $data['lines'] ?? null;

        if (! is_int($orderId) || $orderId < 1 || ! is_array($lines) || ($channelId !== null && (! is_int($channelId) || $channelId < 1))) {
            throw new InventoryRuleViolation('Malformed order payload.', 'invalid_payload');
        }

        $parsed = [];
        foreach ($lines as $line) {
            if (! is_array($line) || ! is_int($line['line_id'] ?? null) || ! is_int($line['variant_id'] ?? null)) {
                throw new InventoryRuleViolation('Malformed order line.', 'invalid_payload');
            }

            $parsed[] = new ReservationLine($line['line_id'], $line['variant_id'], Quantity::positive($line['quantity'] ?? null));
        }

        return new ReservationRequest(self::SOURCE_TYPE, $orderId, $parsed, $channelId);
    }
}
