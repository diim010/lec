<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Contracts;

use Modules\Inventory\Application\Data\MovementData;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Application\Data\StockIssueData;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Application\Data\StockTransferData;
use Modules\Inventory\Domain\Exceptions\InsufficientStock;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;

/**
 * The only writer of on-hand stock. Every call posts append-only movement rows and updates the stock
 * item projection in the same transaction under a row lock. A repeated idempotency key returns the
 * movement recorded the first time instead of posting a second one.
 *
 * @throws InventoryRuleViolation
 * @throws InsufficientStock when on-hand would drop below reserved (or zero) and backorders are denied
 */
interface StockLedger
{
    public function receive(StockReceiptData $data): MovementData;

    public function issue(StockIssueData $data): MovementData;

    public function adjust(StockAdjustmentData $data): MovementData;

    /**
     * @return array{0: MovementData, 1: MovementData} [transfer_out, transfer_in]
     */
    public function transfer(StockTransferData $data): array;
}
