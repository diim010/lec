<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Warehouse codes are unique case-insensitively among live warehouses (matches the database index).
 */
final readonly class UniqueWarehouseCode implements ValidationRule
{
    public function __construct(private ?Warehouse $ignore = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $taken = Warehouse::query()
            ->whereRaw('upper(code) = ?', [mb_strtoupper($value)])
            ->when($this->ignore !== null, fn ($query) => $query->whereKeyNot($this->ignore?->getKey()))
            ->exists();

        if ($taken) {
            $fail(__('validation.unique', ['attribute' => $attribute]));
        }
    }
}
