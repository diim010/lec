<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Address\Address;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Creates or updates a warehouse: normalises the postal address through the Core Address value object,
 * keeps the denormalised country in step and (optionally) replaces the channel assignments in the same transaction.
 */
final class SaveWarehouse extends Action
{
    /**
     * @param  array<string, mixed>  $data  code, name (locale => text), address (country_code, city, ...), country_code, timezone, priority, is_active, is_default
     * @param  array<int, int>|null  $channels  channel id => priority; null leaves the assignments alone
     */
    public function handle(?Warehouse $warehouse, array $data, ?array $channels = null): Warehouse
    {
        $warehouse ??= new Warehouse;

        if (array_key_exists('address', $data) || array_key_exists('country_code', $data)) {
            $raw = [...(array) ($data['address'] ?? $warehouse->address), 'country_code' => $data['country_code'] ?? ($data['address']['country_code'] ?? $warehouse->country_code ?? null)];

            try {
                $address = Address::fromArray($raw)->toArray();
            } catch (InvalidArgumentException) {
                throw new InventoryRuleViolation(__('inventory::errors.invalid_country'), 'invalid_country');
            }

            $data['country_code'] = $address['country_code'];
            $data['address'] = array_filter($address, fn (?string $value): bool => $value !== null);
        }

        if (isset($data['name']) && is_array($data['name'])) {
            $data['name'] = array_filter($data['name'], fn (mixed $text): bool => is_string($text) && trim($text) !== '');
        }

        if (isset($data['code']) && is_string($data['code'])) {
            $data['code'] = mb_strtoupper(trim($data['code']));
        }

        return DB::transaction(function () use ($warehouse, $data, $channels): Warehouse {
            try {
                // The savepoint keeps the surrounding transaction usable when the unique index rejects a racing duplicate.
                DB::transaction(fn () => $warehouse->fill($data)->save());
            } catch (UniqueConstraintViolationException) {
                throw new InventoryRuleViolation(__('inventory::warehouses.errors.code_taken'), 'warehouse_code_taken', 409);
            }

            if ($channels !== null) {
                AssignChannelWarehouses::forWarehouse($warehouse, $channels);
            }

            return $warehouse->refresh();
        });
    }
}
